<?php
/**
 * Currency / bank-account helpers for EU + UK payments (OpenCart).
 * Each supported currency uses its own receiver bank. No cross-currency fallback.
 */
class FenaBankAccountHelper
{
    const MODE_UK   = 'uk';
    const MODE_EUR  = 'eur';
    const MODE_AUTO = 'auto';

    const ADMIN_CURRENCIES = array('GBP', 'EUR', 'SEK', 'CZK', 'RON', 'PLN', 'HUF', 'DKK');
    const EU_CURRENCIES = array('EUR', 'SEK', 'CZK', 'RON', 'PLN', 'HUF', 'DKK');
    const SUPPORTED_CURRENCIES = array('GBP', 'EUR', 'SEK', 'CZK', 'RON', 'PLN', 'HUF', 'DKK');

    /**
     * Absent currency means GBP (legacy UK accounts omit the key).
     *
     * @param array $account
     * @return string
     */
    public static function normalizeCurrency($account)
    {
        $currency = isset($account['currency']) ? strtoupper(trim((string) $account['currency'])) : '';
        return $currency !== '' ? $currency : 'GBP';
    }

    /**
     * @param object $config OpenCart Config
     * @return string
     */
    public static function getMode($config)
    {
        $mode = (string) $config->get('payment_fena_currency_mode');
        if (!in_array($mode, array(self::MODE_UK, self::MODE_EUR, self::MODE_AUTO), true)) {
            return self::MODE_UK;
        }
        return $mode;
    }

    /**
     * Currency → bank account id map. Migrates legacy single bank once.
     *
     * @param object $config OpenCart Config
     * @return array<string,string>
     */
    public static function getBankAccountsMap($config)
    {
        $map = array();

        $raw = $config->get('payment_fena_bank_accounts');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'), true);
            if (is_array($decoded)) {
                foreach ($decoded as $currency => $id) {
                    $currency = strtoupper((string) $currency);
                    $id       = trim((string) $id);
                    if ($currency !== '' && $id !== '') {
                        $map[$currency] = $id;
                    }
                }
            }
        }

        foreach (self::ADMIN_CURRENCIES as $currency) {
            $id = trim((string) $config->get('payment_fena_bank_' . strtolower($currency)));
            if ($id !== '') {
                $map[$currency] = html_entity_decode($id, ENT_QUOTES, 'UTF-8');
            }
        }

        if ($map === array()) {
            $legacy = trim((string) $config->get('payment_fena_bank_id'));
            if ($legacy === '') {
                $legacy = trim((string) $config->get('payment_fena_bank'));
            }
            if ($legacy !== '') {
                $map['GBP'] = html_entity_decode($legacy, ENT_QUOTES, 'UTF-8');
            }
        }

        return $map;
    }

    /**
     * @param array<string,string> $accounts
     * @return string
     */
    public static function buildMapJson($accounts)
    {
        if (!is_array($accounts)) {
            $accounts = array();
        }

        $map = array();
        foreach (self::ADMIN_CURRENCIES as $currency) {
            $id = isset($accounts[$currency]) ? trim((string) $accounts[$currency]) : '';
            if ($id !== '') {
                $map[$currency] = $id;
            }
        }

        return json_encode($map);
    }

    /**
     * @param object $config
     * @return string[]
     */
    public static function getEnabledCurrencies($config)
    {
        $raw = $config->get('payment_fena_enabled_currencies');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'), true);
            if (is_array($decoded)) {
                return array_values(array_intersect(
                    self::SUPPORTED_CURRENCIES,
                    array_map('strtoupper', array_map('strval', $decoded))
                ));
            }
        }

        return array_values(array_intersect(
            self::SUPPORTED_CURRENCIES,
            array_keys(self::getBankAccountsMap($config))
        ));
    }

    /**
     * Presentment currency for create-payment, or null if the gateway should not be offered.
     *
     * @param string $mode
     * @param string $orderCurrency
     * @return string|null
     */
    public static function resolvePaymentCurrency($mode, $orderCurrency)
    {
        $cur = strtoupper(trim((string) $orderCurrency));
        if ($cur === '') {
            $cur = 'GBP';
        }

        switch ($mode) {
            case self::MODE_UK:
                return $cur === 'GBP' ? 'GBP' : null;
            case self::MODE_EUR:
                return self::isEuPresentmentCurrency($cur) ? $cur : null;
            case self::MODE_AUTO:
                if ($cur === 'GBP' || self::isEuPresentmentCurrency($cur)) {
                    return $cur;
                }
                return null;
            default:
                return $cur === 'GBP' ? 'GBP' : null;
        }
    }

    /**
     * Receiver bank key is the exact presentment currency.
     *
     * @param string $mode
     * @param string $orderCurrency
     * @return string|null
     */
    public static function resolveBankCurrency($mode, $orderCurrency)
    {
        return self::resolvePaymentCurrency($mode, $orderCurrency);
    }

    /**
     * @param string $currency
     * @return bool
     */
    public static function isEuPresentmentCurrency($currency)
    {
        return in_array(strtoupper(trim((string) $currency)), self::EU_CURRENCIES, true);
    }

    /**
     * Never falls back to another currency.
     *
     * @param array  $map
     * @param string $bankCurrency
     * @return string|null
     */
    public static function resolveBankAccountId($map, $bankCurrency)
    {
        $cur = strtoupper((string) $bankCurrency);
        if (!isset($map[$cur]) || $map[$cur] === '') {
            return null;
        }
        return (string) $map[$cur];
    }

    /**
     * @param object $config
     * @param string $orderCurrency
     * @return bool
     */
    public static function isAvailableForCurrency($config, $orderCurrency)
    {
        $currency = strtoupper(trim((string) $orderCurrency));
        if ($currency === '') {
            $currency = 'GBP';
        }
        if (!in_array($currency, self::getEnabledCurrencies($config), true)) {
            return false;
        }

        $mode = self::getMode($config);
        $bank = self::resolveBankCurrency($mode, $currency);
        if ($bank === null) {
            return false;
        }

        $map = self::getBankAccountsMap($config);
        return self::resolveBankAccountId($map, $bank) !== null;
    }

    /**
     * Normalize delivery country for Fena (GB → UK).
     *
     * @param string $country
     * @return string
     */
    public static function normalizeCountry($country)
    {
        $country = trim((string) $country);
        if ($country === 'GB' || $country === 'Great Britain' || $country === 'United Kingdom' || strlen($country) !== 2) {
            return 'UK';
        }
        return strtoupper($country);
    }

    /**
     * Collect bank ids posted from the admin form.
     *
     * @param array $post
     * @return array<string,string>
     */
    public static function accountsFromPost($post)
    {
        $accounts = array();
        foreach (self::ADMIN_CURRENCIES as $currency) {
            $key = 'payment_fena_bank_' . strtolower($currency);
            $id = isset($post[$key]) ? trim((string) $post[$key]) : '';
            if ($id !== '') {
                $accounts[$currency] = $id;
            }
        }
        return $accounts;
    }

    /**
     * Validate admin settings before save.
     *
     * @param array $post
     * @return string|null Error message or null if valid
     */
    public static function validateSettings($post)
    {
        $api    = isset($post['payment_fena_api']) ? trim((string) $post['payment_fena_api']) : '';
        $secret = isset($post['payment_fena_secret']) ? trim((string) $post['payment_fena_secret']) : '';

        if ($api === '') {
            return 'Missing Integration ID (Terminal ID).';
        }
        if ($secret === '') {
            return 'Missing Integration Secret.';
        }

        $mode = isset($post['payment_fena_currency_mode']) ? (string) $post['payment_fena_currency_mode'] : self::MODE_UK;
        if (!in_array($mode, array(self::MODE_UK, self::MODE_EUR, self::MODE_AUTO), true)) {
            $mode = self::MODE_UK;
        }

        $enabled = array();
        if (!empty($post['payment_fena_enabled_currencies'])) {
            $decoded = json_decode((string) $post['payment_fena_enabled_currencies'], true);
            if (is_array($decoded)) {
                $enabled = array_values(array_intersect(
                    self::SUPPORTED_CURRENCIES,
                    array_map('strtoupper', array_map('strval', $decoded))
                ));
            }
        }

        $accounts = self::accountsFromPost($post);
        if ($enabled === array()) {
            $enabled = array_keys($accounts);
        }

        if ($mode === self::MODE_UK) {
            $required = array_values(array_intersect(array('GBP'), $enabled));
            if ($required === array()) {
                return 'UK only mode requires GBP to be enabled.';
            }
        } elseif ($mode === self::MODE_EUR) {
            $required = array_values(array_intersect(self::EU_CURRENCIES, $enabled));
            if ($required === array()) {
                return 'European mode requires at least one European currency to be enabled.';
            }
        } else {
            $required = $enabled;
            if ($required === array()) {
                return 'Auto currency mode requires at least one currency to be enabled.';
            }
        }

        foreach ($required as $currency) {
            if (empty($accounts[$currency])) {
                return $currency . ' is enabled but has no receiver bank account.';
            }
        }

        return null;
    }
}
