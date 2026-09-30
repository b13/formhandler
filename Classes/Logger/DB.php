<?php

namespace Typoheads\Formhandler\Logger;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Page\PageInformation;
use Typoheads\Formhandler\Component\AbstractComponent;
use Typoheads\Formhandler\Component\ComponentProcessResult;

/*                                                                        *
 * This script is part of the TYPO3 project - inspiring people to share!  *
 *                                                                        *
 * TYPO3 is free software; you can redistribute it and/or modify it under *
 * the terms of the GNU General Public License version 2 as published by  *
 * the Free Software Foundation.                                          *
 *                                                                        *
 * This script is distributed in the hope that it will be useful, but     *
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHAN-    *
 * TABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General      *
 * Public License for more details.                                       *
 *                                                                        */
/**
 * A logger to store submission information in TYPO3 database
 */
class DB extends AbstractComponent
{
    /**
     * Logs the given values.
     */
    public function process(): ComponentProcessResult
    {

        //set params
        $table = 'tx_formhandler_log';

        $doDisableIPlog = $this->utilityFuncs->getSingle($this->settings, 'disableIPlog');
        $fields = [];
        $normalizedParams = $this->request->getAttribute('normalizedParams');
        if ($normalizedParams instanceof NormalizedParams) {
            $fields['ip'] = $normalizedParams->getRemoteAddress();
        }
        if ((int)$doDisableIPlog === 1) {
            unset($fields['ip']);
        }
        $fields['tstamp'] = time();
        $fields['crdate'] = time();
        $fields['pid'] = $this->utilityFuncs->getSingle($this->settings, 'pid');
        if (!$fields['pid']) {
            /** @var PageInformation $pageInformation */
            $pageInformation = $this->request->getAttribute('frontend.page.information');
            $fields['pid'] = $pageInformation->getId();
        }
        ksort($this->gp);
        $keys = array_keys($this->gp);

        $logParams = $this->gp;

        if (isset($this->settings['fields.'])) {
            foreach ($this->settings['fields.'] as $field => $fieldConf) {
                $field = str_replace('.', '', $field);
                if ($fieldConf['ifIsEmpty'] && (empty($logParams[$field]) || !isset($logParams[$field]))) {
                    $value = $this->utilityFuncs->getSingle($fieldConf, 'ifIsEmpty');
                    $logParams[$field] = $value;
                }
                if ((int)($this->utilityFuncs->getSingle($fieldConf, 'nullIfEmpty')) === 1 && (empty($logParams[$field]) || !isset($logParams[$field]))) {
                    unset($logParams[$field]);
                }
            }
        }
        if (isset($this->settings['excludeFields'])) {
            $excludeFields = $this->utilityFuncs->getSingle($this->settings, 'excludeFields');
            $excludeFields = GeneralUtility::trimExplode(',', $excludeFields);
            foreach ($excludeFields as $excludeField) {
                unset($logParams[$excludeField]);
            }
        }

        if (isset($this->settings['fieldOrder'])) {
            $fieldOrder = $this->utilityFuncs->getSingle($this->settings, 'fieldOrder');
            $fieldOrder = GeneralUtility::trimExplode(',', $fieldOrder);
            $orderedFields = $this->parseFieldOrder($fieldOrder);
            $logParams = $this->sortFields($logParams, $orderedFields);
        }
        $serialized = serialize($logParams);
        $hash = md5(serialize($keys));
        $uniqueHash = sha1(sha1($serialized) . $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] . time() . $this->globals->getRandomID());
        $fields['params'] = $serialized;
        $fields['key_hash'] = $hash;
        $fields['unique_hash'] = $uniqueHash;

        if (isset($this->settings['markAsSpam']) && (int)($this->settings['markAsSpam']) === 1) {
            $fields['is_spam'] = 1;
        }

        if ($this->request !== null) {
            /** @var SiteLanguage $language */
            $language = $this->request->getAttribute('language');
            if ($language !== null) {
                $fields['language'] = $language->getLanguageId();
            }
        }

        //query the database
        $conn = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);

        $conn->insert($table, $fields);
        $insertedUID = (int)$conn->lastInsertId($table);

        $sessionValues = [
            'inserted_uid' => $insertedUID,
            'inserted_tstamp' => $fields['tstamp'],
            'key_hash' => $hash,
            'unique_hash' => $uniqueHash,
        ];
        $this->globals->getSession()->setMultiple($sessionValues);
        $this->gp['inserted_uid'] = $insertedUID;
        $this->gp[$table . '_inserted_uid'] = $this->gp['inserted_uid'];
        return new ComponentProcessResult(null, $this->gp);
    }

    protected function parseFieldOrder($order, $orderedFields = [])
    {
        foreach ($order as $fieldName) {
            if (str_contains($fieldName, '|')) {
                $parts = explode('|', $fieldName);
                $orderedFields = $this->createDeep($orderedFields, $parts);
            } else {
                $orderedFields[$fieldName] = [];
            }
        }
        return $orderedFields;
    }

    protected function createDeep($array, $items)
    {
        if (count($items) > 0) {
            $item = array_shift($items);
            if (!is_array($array[$item])) {
                $array[$item] = [];
            }
            $array[$item] = $this->createDeep($array[$item], $items);
        }
        return $array;
    }

    protected function sortFields($params, $order, $sortedParams = [])
    {
        foreach ($order as $fieldName => $subItems) {
            if (isset($params[$fieldName])) {
                if (count($subItems) === 0) {
                    $sortedParams[$fieldName] = $params[$fieldName];
                } elseif (!is_array($sortedParams[$fieldName])) {
                    $sortedParams[$fieldName] = [];
                    $sortedParams[$fieldName] = $this->sortFields($params[$fieldName], $order[$fieldName], $sortedParams[$fieldName]);
                }
            }
        }
        return $sortedParams;
    }
}
