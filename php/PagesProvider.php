<?php

declare(strict_types=1);

namespace Pages;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;

final class PagesProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        $this->loadExtensionViews();
        $this->loadExtensionMigrations();
        // The activity log of the panel only reads its own language files. This adds ours.
        $this->app->make('translation.loader')->addPath($this->extensionPath('resources', 'activity'));

        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'));
        $this->app->make('router')->pushMiddlewareToGroup('client-api', Gate::class);

        Event::listen(function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'pages') {
                foreach (['agreements', 'versions', 'pages'] as $table) {
                    Schema::dropIfExists("pagesx_$table");
                }
                DB::table('migrations')->where('migration', '2026_12_24_000000_create_pagesx_tables')->delete();
                Cache::forget('pagesx:stamp');
            }
        });
    }
}
