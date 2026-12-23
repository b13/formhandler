<?php

namespace Typoheads\Formhandler\Session;

use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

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
 * Stores form data in the TYPO3 frontend user session (also used for anonymous visitors).
 *
 * TYPO3 persists the data and adds the session cookie to its response, so no native
 * PHP session is involved: the Set-Cookie header of session_start() gets overwritten
 * as soon as the TYPO3 response contains a cookie of its own.
 */
class FrontendUser extends AbstractSession
{
    private const SESSION_KEY = 'formhandler';

    public function set($key, $value): void
    {
        $this->setMultiple([$key => $value]);
    }

    public function setMultiple($values): void
    {
        if (!is_array($values) || $values === []) {
            return;
        }
        $data = $this->load();
        $randomID = $this->globals->getRandomID();
        $data[$randomID] = array_replace($data[$randomID] ?? [], $values);
        $this->save($data);
    }

    public function get($key)
    {
        return $this->load()[$this->globals->getRandomID()][$key] ?? null;
    }

    public function exists()
    {
        return is_array($this->load()[$this->globals->getRandomID()] ?? null);
    }

    public function reset(): void
    {
        $data = $this->load();
        unset($data[$this->globals->getRandomID()]);
        $this->save($data);
    }

    public function init($gp, $settings): void
    {
        parent::init($gp, $settings);

        if (isset($this->gp['submitted'])) {
            return;
        }

        // Remove outdated data of this form
        $data = $this->load();
        $threshold = $this->getOldSessionThreshold();
        $outdated = array_filter(
            $data,
            fn (array $formData): bool => isset($formData['formValuesPrefix'], $formData['creationTstamp'])
                && $formData['formValuesPrefix'] === $this->globals->getFormValuesPrefix()
                && $formData['creationTstamp'] < $threshold
        );
        if ($outdated !== []) {
            $this->save(array_diff_key($data, $outdated));
        }
    }

    private function load(): array
    {
        $data = $this->getFrontendUser()->getKey('ses', self::SESSION_KEY);
        return is_array($data) ? $data : [];
    }

    private function save(array $data): void
    {
        $this->getFrontendUser()->setKey('ses', self::SESSION_KEY, $data);
    }

    private function getFrontendUser(): FrontendUserAuthentication
    {
        return $this->request->getAttribute('frontend.user');
    }
}
