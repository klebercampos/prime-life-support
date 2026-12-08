<?php

declare(strict_types=1);

/** @var \App\Helpers\Mailer $mailer */

$subject = 'RMA {rma_number} issued — {protocol}';
$title = 'RMA issued';
$lines = [
    'Hello {contact},',
    'An RMA document was issued for support ticket <strong>{protocol}</strong>.',
    '<strong>RMA number:</strong> {rma_number}',
    'Download the PDF from the ticket portal when available.',
];

$html = isset($mailer) && $mailer instanceof \App\Helpers\Mailer
    ? $mailer->buildHtml($title, $lines)
    : '<h1>' . $title . '</h1><p>' . implode('</p><p>', $lines) . '</p>';

return [
    'subject' => $subject,
    'body_html' => $html,
    'body_text' => strip_tags(str_replace('<br>', "\n", $html)),
];
