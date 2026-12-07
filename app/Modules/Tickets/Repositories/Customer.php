<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Repositories;

use PDO;

final class Customer
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array{
     *   company_name: string,
     *   account_number?: ?string,
     *   contact_person: string,
     *   email: string,
     *   phone: string,
     *   address: string,
     *   city: string,
     *   state: string,
     *   zip_code: string,
     *   fax?: ?string
     * } $data
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO customers
            (company_name, account_number, contact_person, email, phone, address, city, state, zip_code, fax)
            VALUES
            (:company_name, :account_number, :contact_person, :email, :phone, :address, :city, :state, :zip_code, :fax)'
        );

        $stmt->execute([
            'company_name' => $data['company_name'],
            'account_number' => $data['account_number'] !== '' ? $data['account_number'] : null,
            'contact_person' => $data['contact_person'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'address' => $data['address'],
            'city' => $data['city'],
            'state' => $data['state'],
            'zip_code' => $data['zip_code'],
            'fax' => ($data['fax'] ?? '') !== '' ? $data['fax'] : null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM customers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
