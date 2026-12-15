<?php

namespace App\Http\Api;

use App\Services\Payments\PaymentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Validator;

/** Error body of the merchant API: {"error": {type, code, message, param?}}. */
class ApiError
{
    public const TYPES = [400 => 'invalid_request_error', 401 => 'authentication_error', 403 => 'permission_error',
        404 => 'invalid_request_error', 405 => 'invalid_request_error', 409 => 'idempotency_error', 422 => 'payment_state_error', 429 => 'rate_limit_error'];

    public static function make(string $code, string $message, int $status, ?string $param = null, ?string $type = null): JsonResponse
    {
        return response()->json(['error' => array_filter([
            'type' => $type ?? self::TYPES[$status] ?? 'api_error', 'code' => $code, 'message' => $message, 'param' => $param,
        ], fn ($v) => $v !== null)], $status);
    }

    public static function validation(Validator $v): JsonResponse
    {
        $param = (string) array_key_first($v->errors()->messages());

        return self::make('parameter_invalid', $v->errors()->first($param), 400, $param);
    }

    /** Errors of the payment service: a state problem is 422, anything else keeps its status. */
    public static function payment(PaymentException $e): JsonResponse
    {
        $status = match (true) {
            in_array($e->errorCode, ['invalid_amount', 'invalid_request', 'parameter_invalid', 'livemode_not_allowed', 'currency_not_available', 'wallet_not_registered'], true) => 400,
            $e->status === 409 => 422,
            default => $e->status,
        };

        return self::make($e->errorCode, $e->getMessage(), $status);
    }
}
