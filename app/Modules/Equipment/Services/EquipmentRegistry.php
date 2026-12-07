<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Core\AuditLog;
use App\Modules\Equipment\Repositories\EquipmentRepository;
use App\Modules\Organizations\Services\OrganizationsService;
use PDO;

/**
 * Staff changes and the link used when a ticket is opened. Organization is never guessed from e-mail.
 */
final class EquipmentRegistry
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, string> $fields
     * @return array{id: int, fields: ?array<string, string>}
     */
    public function forNewTicket(string $publicCode, array $fields): array
    {
        $code = trim($publicCode);
        $prefill = new QrPrefill($this->config());
        if ($code !== '' && $prefill->enabled() && PublicCode::isWellFormed($code)) {
            $row = (new EquipmentRepository($this->db))->findActiveByCode($code);
            if ($row !== null) {
                return [
                    'id' => (int) $row['id'],
                    'fields' => $this->canonical($row),
                ];
            }
        }

        $serial = trim((string) ($fields['serial_number'] ?? ''));
        if ($serial !== '') {
            $matches = (new EquipmentRepository($this->db))->findBySerial($serial);
            $chosen = $this->chooseMatch($matches, trim((string) ($fields['model'] ?? '')));
            if ($chosen !== null) {
                return ['id' => (int) $chosen['id'], 'fields' => null];
            }
        }

        $id = (new EquipmentRepository($this->db))->insert([
            'serial_number' => $serial,
            'model' => $fields['model'] ?? '',
            'item_number' => $fields['item_number'] ?? '',
            'product_name' => $fields['product_name'] ?? '',
            'brand' => $fields['brand'] ?? '',
            'purchase_date' => $fields['purchase_date'] ?? '',
            'purchase_origin' => $fields['purchase_origin'] ?? '',
        ]);

        return ['id' => $id, 'fields' => null];
    }

    public function regenerate(int $id, ?int $actorId, ?string $actorEmail, ?string $ip): bool
    {
        $repo = new EquipmentRepository($this->db);
        $row = $repo->find($id);
        if ($row === null) {
            return false;
        }
        $code = PublicCode::generate();
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $taken = $repo->findActiveByCode($code);
            if ($taken === null || (int) $taken['id'] === $id) {
                $existing = $this->db->prepare('SELECT id FROM equipment WHERE public_code = :code AND id <> :id LIMIT 1');
                $existing->execute(['code' => $code, 'id' => $id]);
                if ($existing->fetchColumn() === false) {
                    break;
                }
            }
            $code = PublicCode::generate();
        }
        $repo->replacePublicCode($id, $code);
        (new AuditLog($this->db))->record(
            'equipment.public_code_regenerated',
            'equipment',
            (string) $id,
            $row['public_code_revoked_at'] === null ? 'active' : 'revoked',
            'regenerated',
            $actorId,
            $actorEmail,
            $ip
        );

        return true;
    }

    public function revoke(int $id, ?int $actorId, ?string $actorEmail, ?string $ip): bool
    {
        $repo = new EquipmentRepository($this->db);
        $row = $repo->find($id);
        if ($row === null || $row['public_code_revoked_at'] !== null) {
            return false;
        }
        $repo->revoke($id);
        (new AuditLog($this->db))->record(
            'equipment.public_code_revoked',
            'equipment',
            (string) $id,
            'active',
            'revoked',
            $actorId,
            $actorEmail,
            $ip
        );

        return true;
    }

    public function assignOrganization(int $id, ?int $organizationId, ?int $actorId, ?string $actorEmail, ?string $ip): bool
    {
        $repo = new EquipmentRepository($this->db);
        $row = $repo->find($id);
        if ($row === null) {
            return false;
        }
        if ($organizationId !== null) {
            $org = (new OrganizationsService($this->db))->findById($organizationId);
            if ($org === null || empty($org['is_active'])) {
                return false;
            }
        }
        $before = $row['organization_id'] === null ? 'none' : (string) $row['organization_id'];
        $repo->assignOrganization($id, $organizationId);
        (new AuditLog($this->db))->record(
            'equipment.organization_assigned',
            'equipment',
            (string) $id,
            $before,
            $organizationId === null ? 'none' : (string) $organizationId,
            $actorId,
            $actorEmail,
            $ip
        );

        return true;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function canonical(array $row): array
    {
        return [
            'product_name' => (string) $row['product_name'],
            'brand' => (string) $row['brand'],
            'model' => (string) $row['model'],
            'item_number' => (string) ($row['item_number'] ?? ''),
            'serial_number' => (string) ($row['serial_number'] ?? ''),
            'purchase_date' => (string) ($row['purchase_date'] ?? ''),
            'purchase_origin' => (string) ($row['purchase_origin'] ?? ''),
        ];
    }

    /**
     * @param list<array<string, mixed>> $matches
     * @return array<string, mixed>|null
     */
    private function chooseMatch(array $matches, string $model): ?array
    {
        if ($matches === []) {
            return null;
        }
        if (count($matches) === 1) {
            return $matches[0];
        }
        if ($model === '') {
            return null;
        }
        $same = [];
        foreach ($matches as $row) {
            if (mb_strtolower(trim((string) $row['model'])) === mb_strtolower($model)) {
                $same[] = $row;
            }
        }

        return count($same) === 1 ? $same[0] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return function_exists('app_config') ? app_config() : ['app' => ['env' => 'local']];
    }
}
