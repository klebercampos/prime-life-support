<?php

declare(strict_types=1);

/** @var \App\Helpers\Mailer $mailer */

$subject = 'RMA {rma_number} emitido — {protocol}';
$title = 'RMA emitido';
$lines = [
    'Olá {contact},',
    'Foi emitido um RMA para o chamado <strong>{protocol}</strong>.',
    '<strong>Número do RMA:</strong> {rma_number}',
    'Baixe o PDF no portal do chamado quando disponível.',
];

$html = isset($mailer) && $mailer instanceof \App\Helpers\Mailer
    ? $mailer->buildHtml($title, $lines)
    : '<h1>' . $title . '</h1><p>' . implode('</p><p>', $lines) . '</p>';

return [
    'subject' => $subject,
    'body_html' => $html,
    'body_text' => strip_tags(str_replace('<br>', "\n", $html)),
];
