<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require_once __DIR__ . '/../releases/vdev/version.php';
require_once __DIR__ . '/../releases/vdev/configuration.php';
define('ASSETS_CORE_PATH', '/assets_core_v' . APP_VERSION_STRING);
require_once __DIR__ . '/../releases/vdev/vendor/autoload.php';

use YTassy\Tycms\Application;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizChart;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDataset;

final class ProbeSession extends Session
{
    public function initialize(): void {}
    public function destroy(): void {}
    public function rotateId(): void {}
    public function get(string $key, string|array|object|int|float|bool|null $defaultValue = null): string|array|object|int|float|bool|null
    {
        return match ($key) {
            'user_id' => 1,
            'space_id' => 1,
            default => $defaultValue,
        };
    }
    public function set(string $key, string|array|object|int|float|bool|null $value): void {}
    public function remove(string $key): void {}
}

$app = new Application(new Configuration());
$session = new ProbeSession($app);
$app->initialiseOrThrow(new Request(method: RequestMethod::GET, uri: '/'), initializeSession: false, session: $session, registerRoutes: false);

$chartWf = $app->getOrAddSharedExtensionsClass(WFDataVizChart::class);
$dsWf = $app->getOrAddSharedExtensionsClass(WFDataVizDataset::class);

$charts = $chartWf->getDirectory();
$directory = $dsWf->getEditorDirectory();

echo "can_edit=" . var_export($charts['can_edit'], true) . " can_sql=" . var_export($directory['can_sql'], true) . "\n";
echo "dataset ids: " . implode(', ', array_column($directory['datasets'], 'id')) . "\n";
foreach ($charts['charts'] as $chart) {
    $match = false;
    foreach ($directory['datasets'] as $dataset) {
        if ($dataset['id'] === $chart['dataset_ref']) { $match = true; break; }
    }
    echo "chart {$chart['id']} ref={$chart['dataset_ref']} match=" . var_export($match, true) . " canEditChart=" . var_export($charts['can_edit'] && $match, true) . "\n";
}
