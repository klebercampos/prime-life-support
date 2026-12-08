<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

/**
 * Human-readable, translated labels for outbox event_type / template_key.
 */
final class EventLabels
{
    /**
     * @return array<string, string>
     */
    public static function map(string $locale = 'pt-BR'): array
    {
        if ($locale === 'en-US') {
            return [
                'ticket.verification_requested' => 'Email verification requested',
                'email_verification' => 'Email verification',
                'ticket_opened' => 'Ticket opened',
                'ticket.created' => 'New ticket',
                'ticket_verified' => 'Ticket verified',
                'ticket.verified' => 'Ticket verified',
                'status_changed' => 'Ticket status changed',
                'ticket.status_changed' => 'Ticket status changed',
                'info_requested' => 'Information requested',
                'ticket_assigned' => 'Ticket assigned',
                'ticket.assigned' => 'Ticket assigned',
                'ticket_claimed' => 'Ticket claimed',
                'ticket_merged' => 'Tickets merged',
                'ticket.merged' => 'Tickets merged',
                'message' => 'New message on ticket',
                'message.created' => 'New message on ticket',
                'ticket_message' => 'New message on ticket',
                'participant_invite' => 'Participant invite',
                'participant.invited' => 'Participant invite',
                'participant_verified' => 'Participant verified',
                'participant.verified' => 'Participant verified',
                'access_link' => 'Magic access link',
                'access.link_requested' => 'Magic access link',
                'rma_issued' => 'RMA issued',
                'rma.issued' => 'RMA issued',
                'rma_status_changed' => 'RMA status changed',
                'rma.status_changed' => 'RMA status changed',
                'attachment' => 'Attachment added',
                'ticket_opened_confirmation' => 'Ticket confirmation',
                'ticket_opened_internal' => 'New ticket (staff)',
                'ticket_closed' => 'Ticket closed',
                'ticket_cancelled' => 'Ticket cancelled',
                'responsibility_transferred' => 'Responsibility transferred',
            ];
        }

        return [
            'ticket.verification_requested' => 'Confirmação de e-mail solicitada',
            'email_verification' => 'Confirmação de e-mail',
            'ticket_opened' => 'Chamado aberto',
            'ticket.created' => 'Novo chamado',
            'ticket_verified' => 'Chamado verificado',
            'ticket.verified' => 'Chamado verificado',
            'status_changed' => 'Status do chamado alterado',
            'ticket.status_changed' => 'Status do chamado alterado',
            'info_requested' => 'Informações solicitadas',
            'ticket_assigned' => 'Chamado atribuído',
            'ticket.assigned' => 'Chamado atribuído',
            'ticket_claimed' => 'Chamado assumido',
            'ticket_merged' => 'Chamados mesclados',
            'ticket.merged' => 'Chamados mesclados',
            'message' => 'Nova mensagem no chamado',
            'message.created' => 'Nova mensagem no chamado',
            'ticket_message' => 'Nova mensagem no chamado',
            'participant_invite' => 'Convite de participante',
            'participant.invited' => 'Convite de participante',
            'participant_verified' => 'Participante verificado',
            'participant.verified' => 'Participante verificado',
            'access_link' => 'Link mágico de acesso',
            'access.link_requested' => 'Link mágico de acesso',
            'rma_issued' => 'RMA emitido',
            'rma.issued' => 'RMA emitido',
            'rma_status_changed' => 'Status do RMA alterado',
            'rma.status_changed' => 'Status do RMA alterado',
            'attachment' => 'Anexo adicionado',
            'ticket_opened_confirmation' => 'Confirmação de chamado',
            'ticket_opened_internal' => 'Novo chamado (equipe)',
            'ticket_closed' => 'Chamado encerrado',
            'ticket_cancelled' => 'Chamado cancelado',
            'responsibility_transferred' => 'Responsabilidade transferida',
        ];
    }

    public static function label(string $eventOrTemplate, string $locale = 'pt-BR'): string
    {
        $map = self::map($locale);
        return $map[$eventOrTemplate] ?? $eventOrTemplate;
    }
}
