<?php
/**
 * Catalog payment controller (OpenCart 4) — resolve bank by order currency.
 */
namespace Opencart\Catalog\Controller\Extension\Fena\Payment;

class Fena extends \Opencart\System\Engine\Controller
{
    public function index(): string
    {
        $extensionFena = 'extension/fena/payment/fena';
        $this->load->language($extensionFena);

        $data['language'] = $this->config->get('config_language');
        $data['payment_fena_title'] = $this->config->get('payment_fena_title');
        $data['payment_fena_description'] = $this->config->get('payment_fena_description');
        $data['button_confirm'] = $this->language->get('button_confirm');

        return $this->load->view($extensionFena, $data);
    }

    public function confirm(): void
    {
        $this->load->language('extension/fena/payment/fena');

        require_once DIR_EXTENSION . 'fena/system/library/fena/bank_account_helper.php';

        $json = [];

        if (!isset($this->session->data['order_id'])) {
            $json['error'] = $this->language->get('error_order');
        }

        if (!$json && !$this->isFenaPaymentSelected()) {
            $json['error'] = $this->language->get('error_payment_method');
        }

        if (!$json) {
            $this->load->model('checkout/order');
            $orderInfo = $this->model_checkout_order->getOrder($this->session->data['order_id']);

            if (!$orderInfo) {
                $json['error'] = $this->language->get('error_order');
            } else {
                try {
                    $orderCurrency = strtoupper(trim((string) ($orderInfo['currency_code'] ?? '')));
                    if ($orderCurrency === '') {
                        $orderCurrency = !empty($this->session->data['currency'])
                            ? strtoupper(trim((string) $this->session->data['currency']))
                            : 'GBP';
                    }

                    $mode = \FenaBankAccountHelper::getMode($this->config);
                    $paymentCurrency = \FenaBankAccountHelper::resolvePaymentCurrency($mode, $orderCurrency);
                    $enabled = \FenaBankAccountHelper::getEnabledCurrencies($this->config);

                    if ($paymentCurrency === null || !in_array($paymentCurrency, $enabled, true)) {
                        $json['error'] = sprintf($this->language->get('error_currency'), $orderCurrency);
                    } else {
                        $map = \FenaBankAccountHelper::getBankAccountsMap($this->config);
                        $bankCurrency = \FenaBankAccountHelper::resolveBankCurrency($mode, $orderCurrency);
                        $bankId = $bankCurrency !== null
                            ? \FenaBankAccountHelper::resolveBankAccountId($map, $bankCurrency)
                            : null;

                        if ($bankId === null) {
                            $json['error'] = sprintf($this->language->get('error_bank'), $paymentCurrency);
                        } else {
                            $amount = $this->currency->format($orderInfo['total'], $paymentCurrency, $orderInfo['currency_value'], false);
                            $finalAmount = number_format((float) str_replace(',', '', (string) $amount), 2, '.', '');

                            if ((float) $finalAmount < 0.01) {
                                $json['error'] = $this->language->get('error_amount');
                            } else {
                                $fenaApi = html_entity_decode($this->config->get('payment_fena_api'), ENT_QUOTES, 'UTF-8');
                                $fenaSecret = html_entity_decode($this->config->get('payment_fena_secret'), ENT_QUOTES, 'UTF-8');

                                $fenaCustName = trim($orderInfo['firstname'] . ' ' . $orderInfo['lastname']);
                                $fenaEmail = $orderInfo['email'];

                                $addressLine1 = $orderInfo['shipping_address_1'] ?: $orderInfo['payment_address_1'];
                                $addressLine2 = $orderInfo['shipping_address_2'] ?: $orderInfo['payment_address_2'];
                                $zipCode = $orderInfo['shipping_postcode'] ?: $orderInfo['payment_postcode'];
                                $city = $orderInfo['shipping_city'] ?: $orderInfo['payment_city'];
                                $countryRaw = !empty($orderInfo['shipping_iso_code_2'])
                                    ? $orderInfo['shipping_iso_code_2']
                                    : (!empty($orderInfo['payment_iso_code_2']) ? $orderInfo['payment_iso_code_2'] : '');
                                $country = \FenaBankAccountHelper::normalizeCountry($countryRaw);

                                $baseUrl = $this->config->get('config_secure')
                                    ? $this->config->get('config_ssl')
                                    : $this->config->get('config_url');
                                if (!$baseUrl) {
                                    $baseUrl = $this->config->get('config_url');
                                }
                                $redirectUrl = rtrim((string) $baseUrl, '/') . '/index.php?route=extension/fena/checkout/response';

                                $reference = (string) $this->session->data['order_id'];
                                if (strlen($reference) > 12) {
                                    $reference = substr($reference, -12);
                                }

                                $payload = [
                                    'reference'         => $reference,
                                    'amount'            => $finalAmount,
                                    'currency'          => $paymentCurrency,
                                    'bankAccount'       => $bankId,
                                    'customerName'      => $fenaCustName,
                                    'customerEmail'     => $fenaEmail,
                                    'customRedirectUrl' => $redirectUrl,
                                    'type'              => 'link',
                                    'deliveryAddress'   => [
                                        'addressLine1' => $addressLine1,
                                        'addressLine2' => $addressLine2,
                                        'zipCode'      => $zipCode,
                                        'city'         => $city,
                                        'country'      => $country,
                                    ],
                                ];

                                $url = 'https://epos.api.stage-gcp.fena.co/open/payments/single/create-and-process';

                                $ch = curl_init();
                                curl_setopt($ch, CURLOPT_URL, $url);
                                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                                    'integration-id: ' . $fenaApi,
                                    'secret-key: ' . $fenaSecret,
                                    'Content-Type: application/json',
                                ]);
                                curl_setopt($ch, CURLOPT_POST, 1);
                                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($ch, CURLOPT_TIMEOUT, 60);
                                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

                                $response = curl_exec($ch);
                                $curlErr = curl_error($ch);
                                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                                curl_close($ch);

                                if ($response === false) {
                                    $this->log->write('Fena payment cURL error: ' . $curlErr);
                                    $json['error'] = $this->language->get('error_payment');
                                } else {
                                    $array = json_decode($response, true);
                                    $link = isset($array['result']['link']) ? $array['result']['link'] : '';

                                    if ($httpCode >= 400 || $link === '') {
                                        $this->log->write('Fena payment create failed: ' . print_r($array, true));
                                        $apiMsg = isset($array['message']) ? $array['message'] : '';
                                        if (is_string($apiMsg) && (stripos($apiMsg, 'currency') !== false || stripos($apiMsg, 'EU not') !== false)) {
                                            $json['error'] = $this->language->get('error_currency_env');
                                        } else {
                                            $json['error'] = $this->language->get('error_payment');
                                        }
                                    } else {
                                        $sentStatus = (int) $this->config->get('payment_fena_sent_status_id');
                                        if ($sentStatus > 0) {
                                            $this->model_checkout_order->addHistory(
                                                $this->session->data['order_id'],
                                                $sentStatus,
                                                'Redirected to Fena (' . $paymentCurrency . ' / bank ' . $bankId . ')'
                                            );
                                        }
                                        $json['redirect'] = $link;
                                    }
                                }
                            }
                        }
                    }
                } catch (\Exception $e) {
                    $this->log->write('Fena payment exception: ' . $e->getMessage());
                    $json['error'] = $this->language->get('error_payment');
                }
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    private function isFenaPaymentSelected(): bool
    {
        if (!isset($this->session->data['payment_method'])) {
            return false;
        }

        $method = $this->session->data['payment_method'];

        if (is_string($method)) {
            return $method === 'fena' || $method === 'fena.fena';
        }

        if (is_array($method)) {
            $code = isset($method['code']) ? (string) $method['code'] : '';
            return $code === 'fena' || $code === 'fena.fena' || strpos($code, 'fena') === 0;
        }

        return false;
    }
}
