<?php

namespace App\Http\Controllers;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\AiQuotaException;
use Illuminate\Http\Request;

/**
 * 根路径 AI 网关：/v1/models、/v1/chat/completions、/v1/responses、/v1/messages、/v1/embeddings
 * 使用 BestHubs 虚拟密钥（Authorization: Bearer bh-sk-... 或 x-api-key）。
 */
class AiGatewayController extends Controller
{
    public function __construct(private AiGatewayService $gateway)
    {
    }

    public function models(Request $request)
    {
        try {
            $this->gateway->authenticateKey($request);
        } catch (AiQuotaException $e) {
            return $this->error($e);
        }
        return response()->json($this->gateway->listModels());
    }

    public function chatCompletions(Request $request)
    {
        return $this->proxy($request, 'chat');
    }

    public function responses(Request $request)
    {
        return $this->proxy($request, 'responses');
    }

    public function messages(Request $request)
    {
        return $this->proxy($request, 'messages');
    }

    public function embeddings(Request $request)
    {
        return $this->proxy($request, 'embeddings');
    }

    private function proxy(Request $request, string $endpoint)
    {
        try {
            $key = $this->gateway->authenticateKey($request);
            $extraHeaders = [];
            if ($endpoint === 'messages' && $request->header('anthropic-version')) {
                $extraHeaders['anthropic-version'] = $request->header('anthropic-version');
            }
            return $this->gateway->handle($endpoint, $request->all(), $key->user, $key, $extraHeaders);
        } catch (AiQuotaException $e) {
            return $this->error($e);
        }
    }

    private function error(AiQuotaException $e)
    {
        return response()->json(
            ['error' => ['message' => $e->getMessage(), 'code' => $e->errorCode, 'type' => $e->errorCode]],
            $e->status
        );
    }
}
