<?php

declare(strict_types=1);

/** @var \App\Helpers\Mailer $mailer */

$subject = 'New update on ticket {protocol}';
$title = 'Ticket update';
$lines = [
    'There is a new message on ticket <strong>{protocol}</strong>.',
    '<em>{preview}</em>',
    'Open the customer portal with your protocol or invite link to reply.',
];

$html = isset($mailer) && $mailer instanceof \App\Helpers\Mailer
    ? $mailer->buildHtml($title, $lines)
    : '<h1>' . $title . '</h1><p>' . implode('</p><p>', $lines) . '</p>';

return [
    'subject' => $subject,
    'body_html' => $html,
    'body_text' => strip_tags(str_replace('<br>', "\n", $html)),
];
