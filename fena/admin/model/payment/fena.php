<?php
/**
 * Admin model — validate Fena credentials (OpenCart 4).
 */
namespace Opencart\Admin\Model\Extension\Fena\Payment;

class Fena extends \Opencart\System\Engine\Model
{
    public function getAccessCode($request)
    {
        try {
            $url = 'https://epos.api.stage-gcp.fena.co/open/company/bank-accounts/list?page=1&limit=1';
            $response = $this->sendCurl($url);
            return json_decode($response);
        } catch (\Exception $e) {
            $this->log->write('Fena getAccessCode: ' . $e->getMessage());
            return false;
        }
    }

    public function sendCurl($url)
    {
        if (isset($this->request->post['payment_fena_api'])) {
            $fenaUsername = $this->request->post['payment_fena_api'];
        } else {
            $fenaUsername = $this->config->get('payment_fena_api');
        }

        if (isset($this->request->post['payment_fena_secret'])) {
            $fenaPassword = $this->request->post['payment_fena_secret'];
        } else {
            $fenaPassword = $this->config->get('payment_fena_secret');
        }

        $curlHandle = curl_init($url);
        curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curlHandle, CURLOPT_HTTPHEADER, [
            'integration-id: ' . $fenaUsername,
            'secret-key: ' . $fenaPassword,
            'Content-Type: application/json',
        ]);
        curl_setopt($curlHandle, CURLOPT_TIMEOUT, 60);
        curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($curlHandle, CURLOPT_FORBID_REUSE, 1);
        curl_setopt($curlHandle, CURLOPT_FRESH_CONNECT, 1);

        $response = curl_exec($curlHandle);

        if (curl_errno($curlHandle) != CURLE_OK) {
            $obj = new \stdClass();
            $obj->Errors = 'POST Error: ' . curl_error($curlHandle) . ' URL: ' . $url;
            $this->log->write(['error' => curl_error($curlHandle), 'errno' => curl_errno($curlHandle)]);
            $response = json_encode($obj);
        } else {
            $info = curl_getinfo($curlHandle);
            if ($info['http_code'] != 200) {
                $obj = new \stdClass();
                if (in_array($info['http_code'], [401, 403, 404], true)) {
                    $obj->Errors = 'Please check ID and Secret Key';
                } else {
                    $obj->Errors = 'Error connecting to Fena: ' . $info['http_code'];
                }
                $response = json_encode($obj);
            }
        }

        curl_close($curlHandle);

        return $response;
    }
}
