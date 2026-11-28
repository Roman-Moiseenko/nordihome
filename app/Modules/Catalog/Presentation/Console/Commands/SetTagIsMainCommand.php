<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Console\Commands;

use App\Modules\Catalog\Infrastructure\Models\Tag;
use Illuminate\Console\Command;

/**
 * Устанавливает is_main = true всем меткам.
 */
class SetTagIsMainCommand extends Command
{
    protected $signature = 'catalog:tags-set-main';

    protected $description = 'Установить is_main = true для всех меток';

    public function handle(): void
    {
        $updated = Tag::query()->update(['is_main' => true]);

        $this->info('Обновлено меток: ' . $updated);
    }
}
