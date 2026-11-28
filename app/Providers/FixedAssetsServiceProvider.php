<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\FixedAssets\Changes\AssetChangePostingHandler;
use App\Services\FixedAssets\Disposal\AssetDisposalPostingHandler;
use Illuminate\Support\ServiceProvider;

/**
 * Modul Aset Tetap (Tahap 7D). Menulis jurnal hanya lewat inti akuntansi: penyusutan lewat JournalService,
 * disposisi lewat orkestrator posting (handler + aturan jurnal didaftarkan di sini).
 */
class FixedAssetsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([new AssetDisposalPostingHandler(), new AssetChangePostingHandler()] as $handler) {
            $this->app->make(PostingHandlerRegistry::class)->register($handler);
            $this->app->make(JournalRuleRegistry::class)->register(...$handler->journalRules());
        }
    }
}
