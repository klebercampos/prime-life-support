<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Services;

use App\Modules\Organizations\Repositories\Contact;
use App\Modules\Organizations\Repositories\Organization;
use PDO;
use RuntimeException;

/**
 * Public write/read API for other modules. SQL stays in the repositories.
 */
final class OrganizationsService
{
    public const TYPE_PRIME = Organization::TYPE_PRIME;
    public const TYPE_DISTRIBUTOR = Organization::TYPE_DISTRIBUTOR;
    public const TYPE_END_CUSTOMER = Organization::TYPE_END_CUSTOMER;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return (new Organization($this->db))->findById($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByLegacyCustomerId(int $customerId): ?array
    {
        return (new Organization($this->db))->findByLegacyCustomerId($customerId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByNameAndType(string $name, string $type): ?array
    {
        return (new Organization($this->db))->findByNameAndType($name, $type);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        return (new Organization($this->db))->create($data);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function ensureNamed(string $name, string $type, array $extra = []): array
    {
        return (new Organization($this->db))->ensureNamed($name, $type, $extra);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findContactByOrgEmail(int $organizationId, string $email): ?array
    {
        return (new Contact($this->db))->findByOrgEmail($organizationId, $email);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createContact(array $data): int
    {
        return (new Contact($this->db))->create($data);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findContactById(int $id): ?array
    {
        return (new Contact($this->db))->findById($id);
    }

    /**
     * Active organizations for a manual equipment link. Name and type only.
     *
     * @return list<array{id: int, name: string, type: string}>
     */
    public function listForStaff(): array
    {
        $rows = (new Organization($this->db))->list(null, true);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
            ];
        }

        return $out;
    }

    /**
     * @param array{q?: string, type?: string|null, status?: string, page?: int} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, per_page: int}
     */
    public function search(array $filters = []): array
    {
        return (new Organization($this->db))->search($filters);
    }

    public function deactivate(int $id): void
    {
        $org = (new Organization($this->db))->findById($id);
        if ($org === null) {
            throw new RuntimeException('not_found');
        }
        if ((string) $org['type'] === Organization::TYPE_PRIME) {
            throw new RuntimeException('prime_locked');
        }
        (new Organization($this->db))->setActive($id, false);
    }

    public function activate(int $id): void
    {
        $org = (new Organization($this->db))->findById($id);
        if ($org === null) {
            throw new RuntimeException('not_found');
        }
        (new Organization($this->db))->setActive($id, true);
    }

    /**
     * Primary contact e-mail required for distributors that receive notifications.
     */
    public function hasPrimaryEmail(int $organizationId): bool
    {
        $contacts = (new Contact($this->db))->listByOrganization($organizationId, true);
        foreach ($contacts as $contact) {
            if (!empty($contact['is_primary']) && trim((string) ($contact['email'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }
}
