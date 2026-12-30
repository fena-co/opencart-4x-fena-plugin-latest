<?php
/**
 * Catalog payment model (OpenCart 4) — currency-aware availability.
 */
namespace Opencart\Catalog\Model\Extension\Fena\Payment;

class Fena extends \Opencart\System\Engine\Model
{
    /**
     * OpenCart 4.0.2+ payment method discovery.
     */
    public function getMethods(array $address = []): array
    {
        $this->load->language('extension/fena/payment/fena');

        require_once DIR_EXTENSION . 'fena/system/library/fena/bank_account_helper.php';

        $method_data = [];

        if (!$this->config->get('payment_fena_status')) {
            return $method_data;
        }

        $status = true;

        if (!empty($address)) {
            $query = $this->db->query(
                "SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . (int) $this->config->get('payment_fena_geo_zone_id') . "' AND `country_id` = '" . (int) $address['country_id'] . "' AND (`zone_id` = '" . (int) $address['zone_id'] . "' OR `zone_id` = '0')"
            );

            if ($this->config->get('payment_fena_geo_zone_id') && !$query->num_rows) {
                $status = false;
            }
        }

        if ($status) {
            $currency = !empty($this->session->data['currency'])
                ? $this->session->data['currency']
                : $this->config->get('config_currency');

            if (!\FenaBankAccountHelper::isAvailableForCurrency($this->config, $currency)) {
                $status = false;
            }
        }

        if ($status) {
            $title = $this->config->get('payment_fena_title');
            if ($title === null || $title === '') {
                $title = $this->language->get('heading_title');
            }

            $option_data['fena'] = [
                'code' => 'fena.fena',
                'name' => $title,
            ];

            $method_data = [
                'code'       => 'fena',
                'name'       => $title,
                'option'     => $option_data,
                'sort_order' => (int) $this->config->get('payment_fena_sort_order'),
            ];
        }

        return $method_data;
    }

    /**
     * Backward-compatible alias for older OC4 builds.
     */
    public function getMethod(array $address): array
    {
        $methods = $this->getMethods($address);

        if (!$methods) {
            return [];
        }

        return [
            'code'       => 'fena',
            'title'      => $methods['name'] ?? $this->language->get('heading_title'),
            'sort_order' => $methods['sort_order'] ?? 0,
        ];
    }
}
