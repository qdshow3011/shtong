<?php

namespace App\Console\Commands;

use App\Services\Ai\AiModelSyncService;
use Illuminate\Console\Command;

class SyncAiModels extends Command
{
    protected $signature = 'besthubs:sync-ai-models';

    protected $description = '从 OpenRouter 同步 AI 模型目录（约20个对话模型 + embeddings）';

    public function handle(AiModelSyncService $service): int
    {
        try {
            $result = $service->sync();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info("AI 模型目录已同步：对话 {$result['chat']} 个，embeddings {$result['embedding']} 个。");
        return self::SUCCESS;
    }
}
