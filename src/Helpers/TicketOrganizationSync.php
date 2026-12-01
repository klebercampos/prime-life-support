<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\Contact;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketParticipant;
use PDO;

/**
 * Keeps legacy customers/tickets compatible with Phase 2 organizations.
 */
final class TicketOrganizationSync
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Create/link end-customer org + contact + optional distributor, then participants.
     *
     * @param array<string, mixed> $customerData keys: company_name, account_number, contact_person, email, phone, address, city, state, zip_code, fax
     * @param string $openedByChannel end_customer|distributor|prime
     */
    public function syncNewTicket(
        int $ticketId,
        int $legacyCustomerId,
        array $customerData,
        string $purchaseOrigin,
        string $openedByChannel = 'end_customer'
    ): void {
        $orgModel = new Organization($this->db);
        $contactModel = new Contact($this->db);
        $ticketModel = new Ticket($this->db);
        $participantModel = new TicketParticipant($this->db);

        if (!in_array($openedByChannel, ['end_customer', 'distributor', 'prime'], true)) {
            $openedByChannel = 'end_customer';
        }

        $org = $orgModel->findByLegacyCustomerId($legacyCustomerId);
        if ($org === null) {
            $orgId = $orgModel->create([
                'name' => (string) $customerData['company_name'],
                'type' => Organization::TYPE_END_CUSTOMER,
                'account_number' => $customerData['account_number'] ?? null,
                'email' => $customerData['email'] ?? null,
                'phone' => $customerData['phone'] ?? null,
                'address' => $customerData['address'] ?? null,
                'city' => $customerData['city'] ?? null,
                'state' => $customerData['state'] ?? null,
                'zip_code' => $customerData['zip_code'] ?? null,
                'fax' => $customerData['fax'] ?? null,
                'is_active' => true,
                'legacy_customer_id' => $legacyCustomerId,
            ]);
            $org = $orgModel->findById($orgId);
        }
        $orgId = (int) $org['id'];

        $email = strtolower(trim((string) ($customerData['email'] ?? '')));
        $contact = $email !== '' ? $contactModel->findByOrgEmail($orgId, $email) : null;
        if ($contact === null) {
            $contactId = $contactModel->create([
                'organization_id' => $orgId,
                'name' => (string) $customerData['contact_person'],
                'email' => $email,
                'phone' => $customerData['phone'] ?? null,
                'is_primary' => true,
                'is_active' => true,
            ]);
            $contact = $contactModel->findById($contactId);
        }
        $contactId = (int) $contact['id'];

        $origin = trim($purchaseOrigin);
        $distributorId = null;
        $channel = 'unknown';
        if ($origin === 'Prime Life Science') {
            $channel = 'direct_prime';
        } elseif ($origin !== '' && $origin !== 'Outros') {
            $dist = $orgModel->findByNameAndType($origin, Organization::TYPE_DISTRIBUTOR);
            if ($dist === null) {
                $dist = $orgModel->ensureNamed($origin, Organization::TYPE_DISTRIBUTOR);
            }
            $distributorId = (int) $dist['id'];
            $channel = 'distributor';
        }

        // Opening channel can force distributor participation even for direct sales edge cases
        if ($openedByChannel === 'distributor' && $distributorId === null && $origin !== '' && $origin !== 'Outros') {
            $dist = $orgModel->ensureNamed($origin, Organization::TYPE_DISTRIBUTOR);
            $distributorId = (int) $dist['id'];
            $channel = 'distributor';
        }

        $requesterOrgId = $orgId;
        if ($openedByChannel === 'distributor' && $distributorId !== null) {
            $requesterOrgId = $distributorId;
        } elseif ($openedByChannel === 'prime') {
            $primeOrg = $orgModel->ensureNamed('Prime Life Science Corp.', Organization::TYPE_PRIME);
            $requesterOrgId = (int) $primeOrg['id'];
        }

        $ticketModel->updateOrganizationLinks($ticketId, [
            'requester_contact_id' => $contactId,
            'requester_organization_id' => $requesterOrgId,
            'end_customer_organization_id' => $orgId,
            'distributor_organization_id' => $distributorId,
            'sales_channel' => $channel,
        ]);

        $participantModel->add([
            'ticket_id' => $ticketId,
            'organization_id' => $requesterOrgId,
            'contact_id' => $openedByChannel === 'end_customer' ? $contactId : null,
            'participant_role' => 'requester',
        ]);
        $participantModel->add([
            'ticket_id' => $ticketId,
            'organization_id' => $orgId,
            'contact_id' => $contactId,
            'participant_role' => 'end_customer',
        ]);
        if ($distributorId) {
            $participantModel->add([
                'ticket_id' => $ticketId,
                'organization_id' => $distributorId,
                'participant_role' => 'distributor',
            ]);
        }

        $prime = $orgModel->ensureNamed('Prime Life Science Corp.', Organization::TYPE_PRIME);
        $participantModel->add([
            'ticket_id' => $ticketId,
            'organization_id' => (int) $prime['id'],
            'participant_role' => 'prime_agent',
        ]);
    }
}
