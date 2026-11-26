<?php

namespace App\Http\Controllers;

use App\Services\Pixelforge\Exceptions\InvalidResponseException;
use App\Services\Pixelforge\Exceptions\InvalidSignatureException;
use App\Services\Pixelforge\WebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoint for Pixelforge webhooks.
 *
 * Answers 204 for accepted, duplicate and test events and 400 for requests
 * that fail verification. Any other error surfaces as a 500 (and is logged by
 * the exception handler), which makes Pixelforge retry the delivery.
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookService $webhooks): Response
    {
        try {
            $webhooks->handle($request);
        } catch (InvalidSignatureException) {
            return response('Invalid signature.', 400);
        } catch (InvalidResponseException $e) {
            report($e);

            return response('Malformed event.', 400);
        }

        return response()->noContent();
    }
}
