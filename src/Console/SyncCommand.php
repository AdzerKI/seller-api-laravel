<?php

namespace Opotopo\SellerApi\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemManager;
use Opotopo\SellerApi\Laravel\Catalog\EloquentCatalog;
use Opotopo\SellerApi\Problem;
use Opotopo\SellerApi\Sync\Synchronizer;

class SyncCommand extends Command
{
    protected $signature = 'opotopo:sync
        {--catalog= : Каталог конфигурации; без ключа — все каталоги}
        {--full : Отправить все позиции, включая неизменные}';

    protected $description = 'Синхронизация каталога сайта с площадкой Опотопо';

    public function handle(Synchronizer $synchronizer, FilesystemManager $filesystems): int
    {
        $catalog = $this->option('catalog');
        $catalogs = array_map(
            fn (array $definition) => new EloquentCatalog($definition, $filesystems),
            config('opotopo.catalogs'),
        );
        if ($catalog !== null && ! isset($catalogs[$catalog])) {
            $this->error('Каталога «'.$catalog.'» нет в config/opotopo.php');

            return self::INVALID;
        }
        $report = $synchronizer->run($catalogs, $catalog, (bool) $this->option('full'));
        $this->info(sprintf(
            'Заведено: %d, обновлено: %d, без изменений: %d, снято: %d, отказов: %d',
            $report->created,
            $report->updated,
            $report->skipped,
            $report->archived,
            count($report->failures),
        ));
        if ($report->failures !== []) {
            $this->table(
                ['Каталог', 'Артикул', 'Отказ', 'Причина'],
                array_map(fn (array $failure) => [
                    $failure['catalog'],
                    $failure['sku'],
                    $failure['error'],
                    $failure['text'] ?? Problem::details($failure['details']),
                ], $report->failures),
            );
        }
        if ($report->gitSources !== []) {
            $this->table(
                ['Каталог', 'Артикул', 'Репозиторий', 'Ключ развёртывания', 'Webhook', 'Отказы забора версий'],
                array_map(fn (array $gitSource) => [
                    $gitSource['catalog'],
                    $gitSource['sku'],
                    $gitSource['source']['repositoryUrl'] ?? '',
                    $gitSource['source']['deployPublicKey'] ?? '',
                    $gitSource['source']['webhookUrl'] ?? '',
                    self::fetchFailures($gitSource['source']),
                ], $report->gitSources),
            );
        }
        if ($report->unknownAttributes !== []) {
            $this->table(
                ['Каталог', 'Артикул', 'Характеристики, которых нет у категории'],
                array_map(fn (array $unknown) => [
                    $unknown['catalog'],
                    $unknown['sku'],
                    implode(', ', $unknown['attributes']),
                ], $report->unknownAttributes),
            );
        }
        if ($report->unknownBrands !== []) {
            $this->table(
                ['Каталог', 'Артикул', 'Бренд, которого нет у категории'],
                array_map(array_values(...), $report->unknownBrands),
            );
        }
        if ($report->unsupportedModels !== []) {
            $this->table(
                ['Каталог', 'Артикул', '3D-модель, которую категория не принимает'],
                array_map(array_values(...), $report->unsupportedModels),
            );
        }

        return self::SUCCESS;
    }

    private static function fetchFailures(array $source): string
    {
        $failures = array_filter([
            'failure' => $source['failure'] ?? null,
            'tagFailures' => $source['tagFailures'] ?? [],
        ]);

        return $failures === [] ? '' : json_encode($failures, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
