<?php

/*
 * This file is part of CommSy.
 *
 * (c) Matthias Finck, Dirk Fust, Oliver Hankel, Iver Jackewitz, Michael Janneck,
 * Martti Jeenicke, Detlev Krause, Irina L. Marinescu, Timo Nolte, Bernd Pape,
 * Edouard Simon, Monique Strauss, Jose Mauel Gonzalez Vazquez, Johannes Schultze
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace App\Account;

use App\Entity\Account;
use App\Entity\AccountSetting;
use App\Account\AccountSetting as AccountSettingEnum;

class AccountSettingsManager
{
    public function getSetting(Account $account, AccountSettingEnum $setting): array
    {
        return $this->findSetting($account, $setting) ?? $setting->default();
    }

    /**
     * The value the account has stored, or null if it never made a choice.
     *
     * @return array<string, mixed>|null
     */
    public function findSetting(Account $account, AccountSettingEnum $setting): ?array
    {
        $lookup = $account->getSettings()->filter(fn (AccountSetting $accountSetting) =>
            $accountSetting->getName() === $setting->value);

        return !$lookup->isEmpty() ? $lookup->first()->getValue() : null;
    }

    public function storeSetting(Account $account, AccountSettingEnum $setting, array $value): void
    {
        $accountSetting = new AccountSetting();
        $accountSetting->setName($setting->value);
        $accountSetting->setValue($value);

        $account->setSetting($accountSetting);
    }

    public function removeSetting(Account $account, AccountSettingEnum $setting): void
    {
        $accountSettings = $account->getSettings();

        $lookup = $accountSettings->filter(fn (AccountSetting $accountSetting) =>
            $accountSetting->getName() === $setting->value);

        foreach ($lookup as $accountSetting) {
            $account->removeSetting($accountSetting);
        }
    }
}
