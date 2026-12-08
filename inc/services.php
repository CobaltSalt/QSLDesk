<?php
declare(strict_types=1);

require_once __DIR__ . '/services/LookupAddressTrait.php';
require_once __DIR__ . '/services/CardOutTrait.php';
require_once __DIR__ . '/services/StatusTrait.php';
require_once __DIR__ . '/services/BatchTrait.php';
require_once __DIR__ . '/services/PrintTrait.php';
require_once __DIR__ . '/services/InboundTrait.php';
require_once __DIR__ . '/services/AdminTrait.php';
require_once __DIR__ . '/services/RequestTrait.php';
require_once __DIR__ . '/services/InventoryTrait.php';

final class QslService
{

    private PDO $pdo;
    private array $config;
    private WavelogClient|DemoWavelog $wavelog;
    private array $settings;
    private array $wavelogStationCache = [];
    private array $requestTemplateCache = [];


    use LookupAddressTrait, CardOutTrait, StatusTrait, BatchTrait, PrintTrait, InboundTrait, AdminTrait, RequestTrait, InventoryTrait;


    public function isDemo(): bool
    {
        return $this->wavelog instanceof DemoWavelog;
    }

    private function effectivePublicBase(): string
    {
        $configured = trim((string) ($this->settings['public_base_url'] ?? ''));
        return $configured !== '' ? rtrim($configured, '/') : public_base($this->config);
    }

    public function settings(): array
    {
        return $this->settings;
    }

    private function ownerId(): int
    {
        return Auth::ownerId($this->pdo);
    }

    private function ownerSql(string $alias = ''): string
    {
        return ($alias !== '' ? $alias . '.' : '') . 'owner_user_id = ' . $this->ownerId();
    }

    private function addressScopeSql(string $alias = ''): string
    {
        if (Auth::can($this->pdo, 'address_all')) {
            return '1 = 1';
        }
        return ($alias !== '' ? $alias . '.' : '') . 'owner_user_id = ' . $this->ownerId();
    }

    private function event(string $kind, string $message, string $entity = '', string|int $entityId = '', array $data = []): void
    {
        Db::addEvent($this->pdo, $kind, $message, $entity, $entityId, $data);
    }

    public function __construct(PDO $pdo, array $config, WavelogClient|DemoWavelog|null $wavelog = null)
    {
        $this->pdo = $pdo;
        $this->config = $config;
        $this->wavelog = $wavelog ?? make_wavelog(Auth::wavelogConfig($pdo, $config));
        $this->settings = Settings::all($pdo);
        foreach (PrintSettings::all($pdo) as $printKey => $printValue) {
            $this->settings[$printKey] = $printValue;
        }
        $station = Auth::stationConfig($pdo, $config);
        $this->settings['my_callsign'] = $station['callsign'];
        $this->settings['my_name'] = $station['name'];
        $this->settings['return_addr1'] = $station['addr1'];
        $this->settings['return_addr2'] = $station['addr2'];
        $this->settings['return_addr3'] = $station['addr3'];
        $this->settings['return_addr4'] = $station['addr4'];
        $this->settings['my_country'] = $station['country'];
        $this->settings['my_postcode'] = $station['postcode'];
        $this->settings['station_grid'] = '';
    }

    public function wavelog(): WavelogClient|DemoWavelog
    {
        return $this->wavelog;
    }

    public function config(): array
    {
        return $this->config;
    }

    private static function decode(?string $json): array
    {
        if (!$json) {
            return [];
        }
        $value = json_decode($json, true);
        return is_array($value) ? $value : [];
    }
}
