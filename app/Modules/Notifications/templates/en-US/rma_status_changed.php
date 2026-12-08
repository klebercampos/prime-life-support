<?php

declare(strict_types=1);

/** @var \App\Helpers\Mailer $mailer */

$subject = 'RMA {rma_number} updated — {protocol}';
$title = 'RMA status updated';
$lines = [
    'The RMA <strong>{rma_number}</strong> (ticket {protocol}) status changed to <strong>{status}</strong>.',
];

$html = isset($mailer) && $mailer instanceof \App\Helpers\Mailer
    ? $mailer->buildHtml($title, $lines)
    : '<h1>' . $title . '</h1><p>' . implode('</p><p>', $lines) . '</p>';

return [
    'subject' => $subject,
    'body_html' => $html,
    'body_text' => strip_tags(str_replace('<br>', "\n", $html)),
];
