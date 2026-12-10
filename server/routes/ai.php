<?php

use App\Http\Controllers\AiGatewayController;
use Illuminate\Support\Facades\Route;

// BestHubs AI 网关（根路径，虚拟密钥鉴权）
Route::get('/v1/models', [AiGatewayController::class, 'models']);
Route::post('/v1/chat/completions', [AiGatewayController::class, 'chatCompletions']);
Route::post('/v1/responses', [AiGatewayController::class, 'responses']);
Route::post('/v1/messages', [AiGatewayController::class, 'messages']);
Route::post('/v1/embeddings', [AiGatewayController::class, 'embeddings']);
