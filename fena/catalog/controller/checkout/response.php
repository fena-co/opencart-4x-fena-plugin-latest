<?php
/**
 * Fena customer return URL (extension route) — OpenCart 4.
 */
namespace Opencart\Catalog\Controller\Extension\Fena\Checkout;

class Response extends \Opencart\System\Engine\Controller
{
    public function index(): void
    {
        $this->load->model('checkout/order');

        $status = isset($this->request->get['status']) ? (string) $this->request->get['status'] : '';
        $orderId = isset($this->request->get['order_id']) ? (int) $this->request->get['order_id'] : 0;

        if ($orderId <= 0 && !empty($this->session->data['order_id'])) {
            $orderId = (int) $this->session->data['order_id'];
        }

        $statusMap = [
            'paid'     => ['id' => (int) $this->config->get('payment_fena_paid_status_id'), 'redirect' => 'checkout/success'],
            'rejected' => ['id' => (int) $this->config->get('payment_fena_rejected_status_id'), 'redirect' => 'checkout/failure'],
            'sent'     => ['id' => (int) $this->config->get('payment_fena_sent_status_id'), 'redirect' => 'checkout/checkout'],
            'refunded' => ['id' => (int) $this->config->get('payment_fena_refunded_status_id'), 'redirect' => 'checkout/success'],
        ];

        if ($orderId > 0 && isset($statusMap[$status]) && $statusMap[$status]['id'] > 0) {
            $statusId = $statusMap[$status]['id'];
            $query = $this->db->query(
                "SELECT * FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = '" . (int) $orderId . "' AND `order_status_id` = '" . (int) $statusId . "' LIMIT 1"
            );

            if (empty($query->rows)) {
                $this->model_checkout_order->addHistory($orderId, $statusId, 'Customer returned from Fena: ' . $status);
            }

            $this->response->redirect($this->url->link($statusMap[$status]['redirect'], 'language=' . $this->config->get('config_language'), true));
            return;
        }

        if ($status === 'paid') {
            $this->response->redirect($this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true));
            return;
        }

        $this->response->redirect($this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'), true));
    }
}
