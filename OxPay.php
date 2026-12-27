<?php
/**
 * OxPay Crypto Payment Gateway Adapter for FOSSBilling 0.6+
 *
 * Accept USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL,
 * BTC, and more via OxPay (Non-Custodial Direct Wallet or Custodial Vault).
 *
 * @package   OxPay\FOSSBilling
 * @author    OxWallet / OxLabs <https://oxwallet.app/oxpay>
 * @license   MIT
 * @version   1.0.1
 * @link      https://github.com/Oxchanger/oxpay-fossbilling
 */

class Payment_Adapter_OxPay implements \FOSSBilling\InjectionAwareInterface
{
    public const PLUGIN_VERSION = '1.0.1';

    /** @var array<string, mixed> */
    private array $config = [];

    /** @var \Pimple\Container|null */
    protected ?\Pimple\Container $di = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function setDi(\Pimple\Container $di): void
    {
        $this->di = $di;
    }

    public function getDi(): ?\Pimple\Container
    {
        return $this->di;
    }

    /**
     * Define FOSSBilling gateway metadata and configuration form.
     *
     * @return array<string, mixed>
     */
    public static function getConfig(): array
    {
        return [
            'supports_one_time_payments' => true,
            'supports_subscriptions'     => false,
            'description'                => 'Accept global cryptocurrency payments (USDT, USDC, TON, SOL, BTC) via OxPay in Non-Custodial Direct Wallet or Custodial Vault mode.',
            'logo'                       => [
                'logo'   => 'OxPay/oxpay.png',
                'height' => '45px',
                'width'  => '120px',
            ],
            'form'                       => [
                'api_url'        => [
                    'text',
                    [
                        'label'       => 'OxPay API Base URL',
                        'description' => 'Default: https://oxwallet.app',
                        'required'    => false,
                    ],
                ],
                'api_key'        => [
                    'password',
                    [
                        'label'       => 'OxPay API Key (X-OxPay-Key)',
                        'description' => 'Your Live (oxp_live_...) or Sandbox (oxp_test_...) API key from OxWallet -> OxPay.',
                        'required'    => true,
                    ],
                ],
                'webhook_secret' => [
                    'password',
                    [
                        'label'       => 'Webhook Secret (HMAC-SHA256)',
                        'description' => 'Secret key used to verify X-OxPay-Signature headers on incoming webhooks.',
                        'required'    => true,
                    ],
                ],
                'custody_mode'   => [
                    'select',
                    [
                        'label'        => 'Custody Mode',
                        'multiOptions' => [
                            ''              => 'Use Store Default',
                            'non_custodial' => 'Non-Custodial (Direct to Merchant Wallet)',
                            'custodial'     => 'Custodial (OxPay Merchant Vault)',
                        ],
                        'required'     => false,
                    ],
                ],
            ],
        ];
    }

    /**
     * Generate checkout HTML for paying a FOSSBilling invoice via OxPay.
     *
     * @param mixed $api_admin
     * @param int   $invoice_id
     * @param bool  $subscription
     * @return string
     */
    public function getHtml($api_admin, $invoice_id, $subscription): string
    {
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        if ($apiKey === '') {
            throw new \Payment_Exception('OxPay API Key is not configured.');
        }

        $invoice = $api_admin->invoice_get(['id' => $invoice_id]);
        if (!is_array($invoice) || empty($invoice['id'])) {
            throw new \Payment_Exception('Invoice not found.');
        }

        $custodyMode = trim((string) ($this->config['custody_mode'] ?? ''));
        if (!in_array($custodyMode, ['', 'non_custodial', 'custodial'], true)) {
            $custodyMode = '';
        }

        $buyer = isset($invoice['buyer']) && is_array($invoice['buyer']) ? $invoice['buyer'] : [];
        $buyerName = trim(
            (string) ($buyer['first_name'] ?? '') . ' ' . (string) ($buyer['last_name'] ?? '')
        );
        $buyerEmail = (string) ($buyer['email'] ?? '');

        $returnUrl  = (string) ($this->config['return_url'] ?? '');
        $cancelUrl  = (string) ($this->config['cancel_url'] ?? $returnUrl);
        $webhookUrl = (string) ($this->config['notify_url'] ?? '');

        $title = !empty($invoice['serie_nr'])
            ? ('Invoice #' . $invoice['serie_nr'])
            : ('Invoice #' . $invoice['id']);

        $payload = [
            'amount'      => number_format((float) ($invoice['total'] ?? 0), 2, '.', ''),
            'currency'    => strtoupper((string) ($invoice['currency'] ?? 'USD')),
            'orderId'     => (string) $invoice['id'],
            'title'       => $title,
            'custodyMode' => $custodyMode,
            'returnUrl'   => $returnUrl,
            'cancelUrl'   => $cancelUrl,
            'webhookUrl'  => $webhookUrl,
            'customer'    => [
                'email' => $buyerEmail,
                'name'  => $buyerName,
            ],
            'metadata'    => [
                'platform'      => 'fossbilling',
                'pluginVersion' => self::PLUGIN_VERSION,
            ],
        ];

        $response = $this->request('POST', '/v1/pay/invoices', $payload);
        if (!$response['ok'] || empty($response['data']['invoice']['checkoutUrl'])) {
            $err = $response['error'] !== '' ? $response['error'] : 'Could not create OxPay invoice.';
            throw new \Payment_Exception('OxPay error: ' . $err);
        }

        $checkoutUrl = htmlspecialchars((string) $response['data']['invoice']['checkoutUrl'], ENT_QUOTES, 'UTF-8');

        $html  = '<form method="get" action="' . $checkoutUrl . '" id="oxpay_payment_form">';
        $html .= '<button type="submit" class="btn btn-primary">Pay with Crypto (OxPay)</button>';
        $html .= '</form>';
        $html .= '<script>document.addEventListener("DOMContentLoaded", function(){ var f = document.getElementById("oxpay_payment_form"); if (f) { f.submit(); } });</script>';

        return $html;
    }

    /**
     * Retrieve an OxPay invoice by invoiceCode.
     *
     * @param string $invoiceCode
     * @return array<string, mixed>
     */
    public function getInvoice(string $invoiceCode): array
    {
        return $this->request('GET', '/v1/pay/invoices/' . rawurlencode($invoiceCode));
    }

    /**
     * Process an incoming OxPay webhook IPN callback.
     *
     * @param mixed                $api_admin
     * @param int                  $id
     * @param array<string, mixed> $data
     * @param int                  $gateway_id
     * @return void
     */
    public function processTransaction($api_admin, $id, $data, $gateway_id): void
    {
        $rawBody = isset($data['http_raw_post_data']) && is_string($data['http_raw_post_data'])
            ? $data['http_raw_post_data']
            : (string) file_get_contents('php://input');

        $eventHeader = trim((string) ($_SERVER['HTTP_X_OXPAY_EVENT'] ?? ''));
        $timestamp   = trim((string) ($_SERVER['HTTP_X_OXPAY_TIMESTAMP'] ?? ''));
        $signature   = trim((string) ($_SERVER['HTTP_X_OXPAY_SIGNATURE'] ?? ''));

        $webhookSecret = trim((string) ($this->config['webhook_secret'] ?? ''));
        if ($webhookSecret === '') {
            throw new \Payment_Exception('OxPay webhook secret is not configured.', null, 401);
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
        if ($signature === '' || !hash_equals($expected, $signature)) {
            throw new \Payment_Exception('Invalid OxPay HMAC-SHA256 webhook signature.', null, 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw new \Payment_Exception('Invalid JSON webhook payload.', null, 400);
        }

        $event = $eventHeader !== '' ? $eventHeader : trim((string) ($payload['event'] ?? ''));
        if ($event === 'webhook.test') {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(200);
            }
            echo json_encode([
                'ok'      => true,
                'message' => 'OxPay FOSSBilling webhook verified',
            ]);
            exit;
        }

        $inv = isset($payload['invoice']) && is_array($payload['invoice']) ? $payload['invoice'] : [];

        $rawOrderId = !empty($inv['externalOrderId'])
            ? (string) $inv['externalOrderId']
            : (string) ($inv['orderId'] ?? '');
        $invoiceId  = (int) $rawOrderId;

        $status      = strtoupper(trim((string) ($inv['status'] ?? '')));
        $invoiceCode = trim((string) ($inv['invoiceCode'] ?? ''));
        $txHash      = trim((string) ($inv['txHash'] ?? ''));
        $txnId       = $txHash !== '' ? $txHash : $invoiceCode;
        $symbol      = trim((string) ($inv['symbol'] ?? ''));
        $received    = trim((string) ($inv['receivedCrypto'] ?? ''));
        $currency    = strtoupper(trim((string) ($inv['currency'] ?? 'USD')));

        $paidAmount = 0.0;
        if (isset($inv['fiatAmount']) && is_numeric($inv['fiatAmount'])) {
            $paidAmount = (float) $inv['fiatAmount'];
        } elseif (isset($inv['amount']) && is_numeric($inv['amount'])) {
            $paidAmount = (float) $inv['amount'];
        }

        $tx = $this->di['db']->getExistingModelById('Transaction', $id);
        if ($invoiceId > 0 && empty($tx->invoice_id)) {
            $tx->invoice_id = $invoiceId;
        }
        $targetInvoiceId = (int) ($tx->invoice_id ?: $invoiceId);

        if ($targetInvoiceId <= 0) {
            throw new \Payment_Exception('Missing invoice ID in OxPay webhook payload.', null, 400);
        }

        // Idempotency guard: if this transaction is already processed, return cleanly.
        if ($tx->status === \Model_Transaction::STATUS_PROCESSED) {
            return;
        }

        $invoiceModel = $this->di['db']->getExistingModelById('Invoice', $targetInvoiceId);

        $tx->txn_id     = $txnId;
        $tx->txn_status = $status;
        $tx->amount     = $paidAmount > 0 ? $paidAmount : (float) $invoiceModel->total;
        $tx->currency   = $currency !== '' ? $currency : (string) $invoiceModel->currency;
        $tx->updated_at = date('Y-m-d H:i:s');

        if ($status === 'PAID' || $status === 'OVERPAID') {
            // Check duplicate transaction ID across prior processed transactions.
            if ($txnId !== '') {
                $existing = $this->di['db']->findOne(
                    'Transaction',
                    'txn_id = :txn_id AND status = :status AND id != :id',
                    [
                        ':txn_id' => $txnId,
                        ':status' => \Model_Transaction::STATUS_PROCESSED,
                        ':id'     => $tx->id,
                    ]
                );
                if ($existing) {
                    $tx->status = \Model_Transaction::STATUS_PROCESSED;
                    $tx->note   = 'Duplicate OxPay webhook ignored for tx: ' . $txnId;
                    $this->di['db']->store($tx);
                    return;
                }
            }

            $tx->status = \Model_Transaction::STATUS_PROCESSED;
            $tx->note   = trim("OxPay confirmed {$received} {$symbol} ({$status}). Tx: {$txnId}");
            $this->di['db']->store($tx);

            if ($invoiceModel->status !== \Model_Invoice::STATUS_PAID) {
                $client = $this->di['db']->getExistingModelById('Client', $invoiceModel->client_id);
                $clientService = $this->di['mod_service']('client');
                $clientService->addFunds($client, $tx->amount, 'OxPay Crypto Payment (' . $txnId . ')', [
                    'type'   => 'transaction',
                    'rel_id' => $tx->id,
                ]);

                $invoiceService = $this->di['mod_service']('invoice');
                $invoiceService->payInvoiceWithCredits($invoiceModel);
            }
        } elseif ($status === 'PARTIALLY_PAID') {
            $tx->status = \Model_Transaction::STATUS_RECEIVED;
            $tx->note   = trim("OxPay partial payment received ({$received} {$symbol}). Tx: {$txnId}");
            $this->di['db']->store($tx);
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            $tx->status = \Model_Transaction::STATUS_RECEIVED;
            $tx->note   = 'OxPay invoice ' . strtolower($status) . ' (' . $invoiceCode . ').';
            $this->di['db']->store($tx);
        } else {
            $tx->note = 'OxPay webhook received with status: ' . $status;
            $this->di['db']->store($tx);
        }
    }

    /**
     * Send an HTTP request to the OxPay API using cURL.
     *
     * @param string                    $method
     * @param string                    $path
     * @param array<string, mixed>|null $payload
     * @return array{ok: bool, status: int, data: array<string, mixed>, error: string}
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $baseUrl = rtrim(trim((string) ($this->config['api_url'] ?? 'https://oxwallet.app')), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://oxwallet.app';
        }

        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        $url    = $baseUrl . $path;

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'Failed to initialize cURL.'];
        }

        $headers = [
            'Accept: application/json',
            'X-OxPay-Key: ' . $apiKey,
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        if (strtoupper($method) === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $body      = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'status' => $httpCode, 'data' => [], 'error' => 'cURL error: ' . $curlError];
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        if ($httpCode < 200 || $httpCode >= 300 || empty($decoded['ok'])) {
            $err = !empty($decoded['error']) ? (string) $decoded['error'] : ('HTTP ' . $httpCode . ' from OxPay API.');
            return ['ok' => false, 'status' => $httpCode, 'data' => $decoded, 'error' => $err];
        }

        return ['ok' => true, 'status' => $httpCode, 'data' => $decoded, 'error' => ''];
    }
}
