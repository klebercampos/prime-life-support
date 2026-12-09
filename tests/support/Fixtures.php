<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Users\Repositories\User;
use App\Modules\Users\Repositories\UserRole;
use PDO;

/**
 * Fictitious seed data only — never real people or personal e-mails.
 */
final class Fixtures
{
    public const ADMIN_EMAIL = 'qa.admin@example.test';
    public const ADMIN_PASSWORD = 'QaAdmin-Pass-2026!';
    public const AGENT_EMAIL = 'qa.agent@example.test';
    public const AGENT_PASSWORD = 'QaAgent-Pass-2026!';
    public const FINANCE_EMAIL = 'qa.finance@example.test';
    public const FINANCE_PASSWORD = 'QaFinance-Pass-2026!';
    public const CUSTOMER_EMAIL = 'qa.customer@example.test';

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{
     *   admin_id: int,
     *   agent_id: int,
     *   finance_id: int,
     *   customer_id: int,
     *   product_id: int,
     *   organization_id: int|null
     * }
     */
    public function seedStaffAndOrg(): array
    {
        $adminId = $this->createStaff('QA Admin', self::ADMIN_EMAIL, self::ADMIN_PASSWORD, ['admin']);
        $agentId = $this->createStaff('QA Agent', self::AGENT_EMAIL, self::AGENT_PASSWORD, ['agent']);
        $financeId = $this->createStaff(
            'QA Finance',
            self::FINANCE_EMAIL,
            self::FINANCE_PASSWORD,
            ['agent', 'finance']
        );

        $orgId = null;
        if ($this->tableExists('organizations')) {
            $stmt = $this->db->prepare(
                'INSERT INTO organizations (name, type, is_active, email)
                 VALUES (:name, :type, 1, :email)'
            );
            $stmt->execute([
                'name' => 'QA Distributor Example Ltd',
                'type' => 'distributor',
                'email' => 'qa.distributor@example.test',
            ]);
            $orgId = (int) $this->db->lastInsertId();
        }

        $customer = $this->createCustomer(self::CUSTOMER_EMAIL, 'QA Customer Co');
        $product = $this->createProduct($customer['id'], 'SN-QA-0001');

        return [
            'admin_id' => $adminId,
            'agent_id' => $agentId,
            'finance_id' => $financeId,
            'customer_id' => $customer['id'],
            'product_id' => $product['id'],
            'organization_id' => $orgId,
        ];
    }

    /**
     * @return array{id: int, email: string, company: string}
     */
    public function createCustomer(string $email, string $company): array
    {
        $stmt = $this->db->prepare(
            'INSERT INTO customers (company_name, contact_person, email, phone, address, city, state, zip_code)
             VALUES (:company, :contact, :email, :phone, :address, :city, :state, :zip)'
        );
        $stmt->execute([
            'company' => $company,
            'contact' => 'QA Contact',
            'email' => strtolower($email),
            'phone' => '+1 555 0100',
            'address' => '100 Example Ave',
            'city' => 'Example City',
            'state' => 'FL',
            'zip' => '33431',
        ]);

        return [
            'id' => (int) $this->db->lastInsertId(),
            'email' => strtolower($email),
            'company' => $company,
        ];
    }

    /**
     * @return array{id: int, serial: string}
     */
    public function createProduct(int $customerId, string $serial): array
    {
        $stmt = $this->db->prepare(
            'INSERT INTO products (customer_id, product_name, brand, model, serial_number, purchase_origin)
             VALUES (:customer, :product, :brand, :model, :serial, :origin)'
        );
        $stmt->execute([
            'customer' => $customerId,
            'product' => 'QA Analyzer',
            'brand' => 'Prime',
            'model' => 'QA-100',
            'serial' => $serial,
            'origin' => 'direct',
        ]);

        return ['id' => (int) $this->db->lastInsertId(), 'serial' => $serial];
    }

    /**
     * @return array{id: int, protocol: string, email: string, customer_id: int, product_id: int}
     */
    public function createTicket(
        string $email,
        string $status = TicketStatus::OPEN,
        ?string $protocol = null
    ): array {
        $customer = $this->createCustomer($email, 'QA Co ' . bin2hex(random_bytes(2)));
        $product = $this->createProduct($customer['id'], 'SN-' . strtoupper(bin2hex(random_bytes(3))));
        $protocol ??= 'PLS-QA' . strtoupper(bin2hex(random_bytes(4)));
        $id = (new Ticket($this->db))->create([
            'protocol' => $protocol,
            'customer_id' => $customer['id'],
            'product_id' => $product['id'],
            'issue_description' => 'Synthetic QA issue for ' . $protocol,
            'status' => $status,
            'opened_by_channel' => 'end_customer',
        ]);

        return [
            'id' => $id,
            'protocol' => $protocol,
            'email' => strtolower($email),
            'customer_id' => $customer['id'],
            'product_id' => $product['id'],
        ];
    }

    public function addParticipant(
        int $ticketId,
        string $email,
        string $status = 'active',
        string $role = 'end_customer',
        string $name = 'QA Participant'
    ): int {
        return (new ParticipantsService($this->db))->addEmail(
            $ticketId,
            strtolower($email),
            $name,
            $status,
            $role,
            20
        );
    }

    /**
     * @param list<string> $roles
     */
    public function createStaff(string $name, string $email, string $password, array $roles): int
    {
        $user = new User($this->db);
        $existing = $user->findByEmail($email);
        $primary = $roles[0] ?? 'agent';
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $user->update($id, $name, $email, $primary, true, $password);
            (new UserRole($this->db))->replaceStaffRoles($id, $roles);

            return $id;
        }

        $id = $user->create($name, $email, $password, $primary, true);
        (new UserRole($this->db))->replaceStaffRoles($id, $roles);

        return $id;
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$table]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
