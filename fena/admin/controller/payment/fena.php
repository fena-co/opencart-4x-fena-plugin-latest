<?php
/**
 * Fena payment admin controller (OpenCart 4) — EU + UK currency modes.
 */
namespace Opencart\Admin\Controller\Extension\Fena\Payment;

class Fena extends \Opencart\System\Engine\Controller
{
    public function index(): void
    {
        $extensionFena = 'extension/fena/payment/fena';
        $this->load->language($extensionFena);
        $this->document->setTitle($this->language->get('heading_title'));
        $this->document->addStyle('../extension/fena/admin/view/stylesheet/fena_admin.css');

        require_once DIR_EXTENSION . 'fena/system/library/fena/bank_account_helper.php';

        $userToken = 'user_token=';

        $data['breadcrumbs'] = [];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', $userToken . $this->session->data['user_token']),
        ];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link('marketplace/extension', $userToken . $this->session->data['user_token'] . '&type=payment'),
        ];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link($extensionFena, $userToken . $this->session->data['user_token']),
        ];

        $fields = [
            'payment_fena_api',
            'payment_fena_secret',
            'payment_fena_status',
            'payment_fena_mode',
            'payment_fena_title',
            'payment_fena_description',
            'payment_fena_currency_mode',
            'payment_fena_enabled_currencies',
            'payment_fena_bank_gbp',
            'payment_fena_bank_eur',
            'payment_fena_bank_sek',
            'payment_fena_bank_czk',
            'payment_fena_bank_ron',
            'payment_fena_bank_pln',
            'payment_fena_bank_huf',
            'payment_fena_bank_dkk',
            'payment_fena_bank_gbp_name',
            'payment_fena_bank_eur_name',
            'payment_fena_bank_sek_name',
            'payment_fena_bank_czk_name',
            'payment_fena_bank_ron_name',
            'payment_fena_bank_pln_name',
            'payment_fena_bank_huf_name',
            'payment_fena_bank_dkk_name',
            'payment_fena_bank_accounts',
            'payment_fena_bank',
            'payment_fena_bank_id',
            'payment_fena_bank_name',
            'payment_fena_sent_status_id',
            'payment_fena_paid_status_id',
            'payment_fena_rejected_status_id',
            'payment_fena_refunded_status_id',
            'payment_fena_sort_order',
        ];

        foreach ($fields as $field) {
            if (isset($this->request->post[$field])) {
                $data[$field] = $this->request->post[$field];
            } else {
                $data[$field] = $this->config->get($field);
            }
        }

        if (empty($data['payment_fena_bank_gbp']) && !empty($data['payment_fena_bank_id'])) {
            $data['payment_fena_bank_gbp'] = $data['payment_fena_bank_id'];
            $data['payment_fena_bank_gbp_name'] = !empty($data['payment_fena_bank_name']) ? $data['payment_fena_bank_name'] : $data['payment_fena_bank_id'];
        }
        if (empty($data['payment_fena_currency_mode'])) {
            $data['payment_fena_currency_mode'] = \FenaBankAccountHelper::MODE_UK;
        }
        if (empty($data['payment_fena_title'])) {
            $data['payment_fena_title'] = 'Pay with Fena';
        }
        if (empty($data['payment_fena_description'])) {
            $data['payment_fena_description'] = 'Pay via Fena using your bank.';
        }
        $accounts = array();
        foreach (\FenaBankAccountHelper::ADMIN_CURRENCIES as $code) {
            $key = 'payment_fena_bank_' . strtolower($code);
            if (!empty($data[$key])) {
                $accounts[$code] = $data[$key];
            }
        }
        if (empty($data['payment_fena_bank_accounts'])) {
            $data['payment_fena_bank_accounts'] = \FenaBankAccountHelper::buildMapJson($accounts);
        }
        $enabled = array();
        if (!empty($data['payment_fena_enabled_currencies'])) {
            $decoded = json_decode(html_entity_decode((string) $data['payment_fena_enabled_currencies'], ENT_QUOTES, 'UTF-8'), true);
            if (is_array($decoded)) {
                $enabled = $decoded;
            }
        }
        if ($enabled === array()) {
            $enabled = array_keys($accounts);
            if ($enabled === array()) {
                $enabled = ($data['payment_fena_currency_mode'] === \FenaBankAccountHelper::MODE_EUR) ? array('EUR') : array('GBP');
            }
            $data['payment_fena_enabled_currencies'] = json_encode($enabled);
        }
        $cards = array();
        foreach (\FenaBankAccountHelper::ADMIN_CURRENCIES as $code) {
            $key = strtolower($code);
            $cards[$code] = array(
                'id' => isset($data['payment_fena_bank_' . $key]) ? $data['payment_fena_bank_' . $key] : '',
                'name' => isset($data['payment_fena_bank_' . $key . '_name']) ? $data['payment_fena_bank_' . $key . '_name'] : '',
                'enabled' => in_array($code, $enabled, true),
            );
        }
        $data['fena_currency_cards'] = $cards;

        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

        $data['redirect_url'] = rtrim(HTTP_CATALOG, '/') . '/index.php?route=extension/fena/checkout/response';
        $data['notification_url'] = rtrim(HTTP_CATALOG, '/') . '/index.php?route=extension/fena/checkout/webhook';
        $data['logo_url'] = rtrim(HTTP_CATALOG, '/') . '/extension/fena/admin/view/image/payment/fena-logo.svg';
        $data['support_mail'] = 'mailto:support@fena.co?subject=' . rawurlencode('OpenCart Plugin Support Request');

        $data['save'] = $this->url->link($extensionFena . '|save', $userToken . $this->session->data['user_token']);
        $data['back'] = $this->url->link('marketplace/extension', $userToken . $this->session->data['user_token'] . '&type=payment');

        $data['heading_title'] = $this->language->get('heading_title');
        $data['text_edit'] = $this->language->get('text_edit');
        $data['text_enabled'] = $this->language->get('text_enabled');
        $data['text_disabled'] = $this->language->get('text_disabled');
        $data['text_terminal_id'] = $this->language->get('text_terminal_id');
        $data['text_secret_key'] = $this->language->get('text_secret_key');
        $data['text_title'] = $this->language->get('text_title');
        $data['text_description'] = $this->language->get('text_description');
        $data['entry_status'] = $this->language->get('entry_status');
        $data['entry_order_status_sent'] = $this->language->get('entry_order_status_sent');
        $data['entry_order_status_paid'] = $this->language->get('entry_order_status_paid');
        $data['entry_order_status_rejected'] = $this->language->get('entry_order_status_rejected');
        $data['entry_order_status_refunded'] = $this->language->get('entry_order_status_refunded');
        $data['button_save'] = $this->language->get('button_save');
        $data['button_back'] = $this->language->get('button_back');
        $data['text_currency_mode'] = $this->language->get('text_currency_mode');
        $data['text_mode_uk'] = $this->language->get('text_mode_uk');
        $data['text_mode_eur'] = $this->language->get('text_mode_eur');
        $data['text_mode_auto'] = $this->language->get('text_mode_auto');
        $data['text_bank_gbp'] = $this->language->get('text_bank_gbp');
        $data['text_bank_eur'] = $this->language->get('text_bank_eur');
        $data['entry_sort_order'] = $this->language->get('entry_sort_order');

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view($extensionFena, $data));
    }

    public function install(): void
    {
        // Reserved for future schema; settings are stored via setting/setting.
    }

    public function uninstall(): void
    {
        // Reserved for future cleanup.
    }

    public function save(): void
    {
        $extensionFena = 'extension/fena/payment/fena';
        $this->load->language($extensionFena);

        require_once DIR_EXTENSION . 'fena/system/library/fena/bank_account_helper.php';

        $json = [];

        if (!$this->user->hasPermission('modify', $extensionFena)) {
            $json['error'] = $this->language->get('error_permission');
        }

        if (!$json) {
            $msg = \FenaBankAccountHelper::validateSettings($this->request->post);
            if ($msg !== null) {
                $json['error'] = $msg;
            }
        }

        if (!$json) {
            $post = $this->request->post;

            $accounts = \FenaBankAccountHelper::accountsFromPost($post);
            $post['payment_fena_bank_accounts'] = \FenaBankAccountHelper::buildMapJson($accounts);

            $mode = isset($post['payment_fena_currency_mode']) ? $post['payment_fena_currency_mode'] : \FenaBankAccountHelper::MODE_UK;
            $legacyId = !empty($accounts['GBP']) ? $accounts['GBP'] : (reset($accounts) ?: '');
            if ($mode === \FenaBankAccountHelper::MODE_EUR) {
                foreach (\FenaBankAccountHelper::EU_CURRENCIES as $code) {
                    if (!empty($accounts[$code])) { $legacyId = $accounts[$code]; break; }
                }
            }
            $post['payment_fena_bank_id'] = $legacyId;
            $post['payment_fena_bank'] = $legacyId;

            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('payment_fena', $post);
            $json['success'] = $this->language->get('text_success');
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
