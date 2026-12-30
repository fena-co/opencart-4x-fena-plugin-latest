<?php
/**
 * Fena webhook (extension route) — OpenCart 4.
 */
namespace Opencart\Catalog\Controller\Extension\Fena\Checkout;

class Webhook extends \Opencart\System\Engine\Controller
{
    public function index(): void
    {
        require_once DIR_EXTENSION . 'fena/system/library/fena/webhook_signature.php';

        $raw = file_get_contents('php://input');
        $this->log->write('Fena webhook: ' . $raw);

        if (!is_string($raw) || $raw === '' || !\FenaWebhookSignature::verify($raw)) {
            $this->response->addHeader('HTTP/1.1 401 Unauthorized');
            $this->response->setOutput('invalid signature');
            return;
        }

        $data = json_decode($raw, true);

        if (!is_array($data) || empty($data['reference']) || empty($data['status'])) {
            $this->response->addHeader('HTTP/1.1 400 Bad Request');
            $this->response->setOutput('invalid payload');
            return;
        }

        $orderId = (int) $data['reference'];
        $status = (string) $data['status'];
        $txn = isset($data['transaction']) ? (string) $data['transaction'] : '';

        $this->load->model('checkout/order');

        $message = $txn !== '' ? ('Transaction ID: ' . $txn) : ('Fena webhook: ' . $status);

        $statusMap = [
            'paid'     => (int) $this->config->get('payment_fena_paid_status_id'),
            'sent'     => (int) $this->config->get('payment_fena_sent_status_id'),
            'rejected' => (int) $this->config->get('payment_fena_rejected_status_id'),
            'refunded' => (int) $this->config->get('payment_fena_refunded_status_id'),
        ];

        if (!isset($statusMap[$status]) || $statusMap[$status] <= 0) {
            $this->response->setOutput('ignored');
            return;
        }

        $statusId = $statusMap[$status];

        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = '" . (int) $orderId . "' AND `order_status_id` = '" . (int) $statusId . "' LIMIT 1"
        );

        if (empty($query->rows)) {
            $this->model_checkout_order->addHistory($orderId, $statusId, $message);
        }

        $this->response->setOutput('ok');
    }
}
