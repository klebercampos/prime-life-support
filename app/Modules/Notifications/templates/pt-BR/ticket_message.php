<?php

declare(strict_types=1);

/** @var \App\Helpers\Mailer $mailer */

$subject = 'Nova mensagem no chamado {protocol}';
$title = 'Nova mensagem no chamado';
$lines = [
    'Há uma nova mensagem no chamado <strong>{protocol}</strong>.',
    '<em>{preview}</em>',
    'Acesse o portal com seu protocolo ou link de convite para responder.',
];

// Placeholders filled by NotificationTemplates::loadFile
$html = isset($mailer) && $mailer instanceof \App\Helpers\Mailer
    ? $mailer->buildHtml($title, $lines)
    : '<h1>' . $title . '</h1><p>' . implode('</p><p>', $lines) . '</p>';

return [
    'subject' => $subject,
    'body_html' => $html,
    'body_text' => strip_tags(str_replace('<br>', "\n", $html)),
];
