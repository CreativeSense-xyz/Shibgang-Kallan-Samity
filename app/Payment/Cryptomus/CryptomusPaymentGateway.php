<?php

namespace App\Payment\Cryptomus;

use App\Facades\TransactionFacade as Transaction;
use App\Models\PaymentGateway;
use App\Payment\PaymentGateway as PaymentGatewayInterface;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

class CryptomusPaymentGateway implements PaymentGatewayInterface
{
    private const CRYPTOMUS_API_URL = 'https://api.cryptomus.com/v1';

    private string $apiKey;

    private string $merchantId;

    /**
     * @throws Exception
     */
    public function __construct()
    {
        $credentials = PaymentGateway::getCredentials('cryptomus');

        if (empty($credentials['api_key']) || empty($credentials['merchant_id'])) {
            throw new Exception('Cryptomus API credentials are not set.');
        }

        $this->apiKey = $credentials['api_key'];
        $this->merchantId = $credentials['merchant_id'];
    }

    /**
     * Handle deposit requests by interacting with the Cryptomus API.
     *
     * @param  float  $amount  The amount for the transaction.
     * @param  string  $currency  The currency for the transaction.
     * @param  string  $txid  The unique transaction ID.
     * @return string The redirection to the payment URL.
     *
     * @throws Exception
     */
    public function deposit($amount, $currency, $txid): string
    {
        $payload = [
            'merchant_id' => $this->merchantId,
            'amount' => $amount,
            'currency' => $currency,
            'order_id' => $txid,
            'callback_url' => route('ipn.handle', ['gateway' => 'cryptomus']),
            'success_url' => route('status.success', ['txid' => $txid]),
            'fail_url' => route('status.cancel', ['txid' => $txid]),
        ];

        $response = Http::withHeaders([
            'Authorization' => $this->apiKey,
        ])->post(self::CRYPTOMUS_API_URL.'/payment', $payload);

        if ($response->failed()) {
            throw new Exception('Failed to initiate payment with Cryptomus.');
        }

        $responseData = $response->json();

        if (! isset($responseData['result']['payment_url'])) {
            throw new Exception('Cryptomus response does not contain a payment URL.');
        }

        return $responseData['result']['payment_url'];
    }

    /**
     * Handle IPN (Instant Payment Notification) requests from Cryptomus.
     */
    public function handleIPN(Request $request): Response
    {
        $data = $request->all();

        // Verify the signature
        $providedSignature = $data['signature'] ?? '';
        $calculatedSignature = hash_hmac('sha256', json_encode($data), $this->apiKey);

        if ($providedSignature !== $calculatedSignature) {
            return response('Invalid signature', 403);
        }

        // Process the payment status
        $orderId = $data['order_id'] ?? null;
        $status = $data['status'] ?? null;

        if ($orderId && $status === 'success') {
            Transaction::completeTransaction($orderId);
            return response('OK', 200);
        }

        return response('Invalid status', 400);
    }
}
