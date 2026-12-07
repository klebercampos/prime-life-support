<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var array<string, string> $old */
/** @var ?array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $messages */
/** @var list<array<string, mixed>> $attachments */
/** @var list<array<string, mixed>> $events */
/** @var mixed $flashMessage */
/** @var string $accessTokenPlain */
/** @var string $viewer */

$errors = $errors ?? [];
$old = $old ?? [];
$ticket = $ticket ?? null;
$messages = $messages ?? [];
$attachments = $attachments ?? [];
$events = $events ?? [];
$accessTokenPlain = $accessTokenPlain ?? '';
$viewer = $viewer ?? 'end_customer';
$protocolValue = e($old['protocol'] ?? ($_GET['protocol'] ?? ''));
$emailValue = e($old['email'] ?? ($_GET['email'] ?? ''));
$tokenValue = e($accessTokenPlain !== '' ? $accessTokenPlain : ($old['token'] ?? ($_GET['token'] ?? '')));
?>
<section class="space-y-6">
    <div class="page-head">
        <p class="kicker" data-i18n="brand.support">Suporte &amp; RMA</p>
        <h1 data-i18n="client.track_title">Acompanhar Chamado</h1>
        <p data-i18n="client.track_subtitle">Informe o protocolo e o e-mail, ou use o link de convite.</p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flashMessage): ?>
        <div class="alert alert-success" data-i18n="client.message_sent">Mensagem enviada com sucesso.</div>
    <?php endif; ?>

    <?php if ($ticket === null): ?>
        <form method="post" action="/?route=ticket/lookup" class="card p-6">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.protocol">Protocolo</span>
                    <input name="protocol" value="<?= $protocolValue ?>" placeholder="PLS-XXXXXXXXXX" class="form-input font-mono" data-i18n="client.protocol_placeholder" data-i18n-attr="placeholder">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.email">E-mail</span>
                    <input type="email" name="email" value="<?= $emailValue ?>" class="form-input">
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.invite_token">Token de convite (opcional)</span>
                    <input name="token" value="<?= $tokenValue ?>" class="form-input font-mono" autocomplete="off">
                </label>
            </div>
            <div class="mt-4">
                <button type="submit" class="btn btn-primary" data-i18n="common.search">Buscar</button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($ticket !== null): ?>
        <article class="card space-y-6 p-6">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.protocol">Protocolo</p>
                    <h2 class="font-mono text-xl font-semibold text-slate-900"><?= e((string) $ticket['protocol']) ?></h2>
                    <p class="mt-1 text-sm text-slate-600"><?= e((string) $ticket['company_name']) ?> — <?= e((string) $ticket['contact_person']) ?></p>
                    <p class="mt-1 text-xs text-slate-500">
                        <span data-i18n="client.viewing_as">Visualizando como</span>:
                        <span data-i18n="client.channel.<?= e($viewer) ?>"><?= e($viewer) ?></span>
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="common.status">Status</p>
                    <?php $ticketCode = status_code($ticket); ?>
                    <span class="status-pill" data-status="<?= e($ticketCode) ?>" data-i18n="tickets.status.<?= e($ticketCode) ?>"><?= e(__('tickets.status.' . $ticketCode)) ?></span>
                </div>
            </header>

            <div class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.product_name">Nome do produto</p>
                    <p class="mt-1 text-slate-800"><?= e((string) $ticket['product_name']) ?> (<?= e((string) $ticket['brand']) ?> / <?= e((string) $ticket['model']) ?>)</p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.serial_number">Número de série</p>
                    <p class="mt-1 text-slate-800"><?= e((string) $ticket['serial_number']) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.purchase_origin">Origem da compra</p>
                    <p class="mt-1 text-slate-800"><?= e((string) $ticket['purchase_origin']) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.issue_description">Descreva o problema</p>
                    <p class="mt-1 whitespace-pre-wrap text-slate-800"><?= e((string) $ticket['issue_description']) ?></p>
                </div>
            </div>

            <?php if ($events !== []): ?>
                <section>
                    <h3 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.events">Eventos</h3>
                    <ol class="space-y-2 text-sm text-slate-700">
                        <?php foreach ($events as $ev): ?>
                            <li>
                                <time class="text-xs text-slate-400" title="<?= e(format_date($ev['created_at'] ?? '')) ?>"><?= e(format_date($ev['created_at'] ?? '')) ?></time>
                                — <?= e(event_text($ev)) ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <section>
                <h3 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.timeline">Histórico do chamado</h3>
                <ol class="space-y-3 border-l-2 border-slate-200 pl-4">
                    <?php if ($messages === []): ?>
                        <li class="text-sm text-slate-500" data-i18n="client.timeline_empty">Nenhuma mensagem ainda.</li>
                    <?php else: ?>
                        <?php foreach ($messages as $msg): ?>
                            <li class="relative">
                                <span class="absolute -left-[1.35rem] top-1.5 h-2.5 w-2.5 rounded-full <?= $msg['sender_type'] === 'AGENT' ? 'bg-sky-600' : 'bg-slate-400' ?>"></span>
                                <div class="rounded border border-slate-100 bg-slate-50 px-3 py-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                        <span>
                                            <?= e((string) $msg['sender_name']) ?>
                                            ·
                                            <span data-i18n="<?= $msg['sender_type'] === 'AGENT' ? 'client.sender_agent' : 'client.sender_client' ?>">
                                                <?= $msg['sender_type'] === 'AGENT' ? 'Atendente' : 'Cliente' ?>
                                            </span>
                                        </span>
                                        <time title="<?= e(format_date($msg['created_at'] ?? '')) ?>"><?= e(format_date($msg['created_at'] ?? '')) ?></time>
                                    </div>
                                    <p class="mt-2 whitespace-pre-wrap text-sm text-slate-800"><?= e((string) $msg['message']) ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ol>
            </section>

            <?php if ($attachments !== []): ?>
                <section>
                    <h3 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.attachments_list">Anexos</h3>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($attachments as $file): ?>
                            <li>
                                <a class="link" href="/?route=file/download&amp;id=<?= (int) $file['id'] ?><?= $tokenValue !== '' ? '&amp;token=' . rawurlencode(html_entity_decode($tokenValue)) : '' ?>" rel="noopener">
                                    <?= e((string) $file['file_name']) ?>
                                </a>
                                <span class="text-slate-400">· <time title="<?= e(format_date($file['uploaded_at'] ?? '')) ?>"><?= e(format_date($file['uploaded_at'] ?? '')) ?></time></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <section class="border-t border-slate-100 pt-6">
                <h3 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.send_message">Enviar nova mensagem</h3>
                <form method="post" action="/?route=ticket/message" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="protocol" value="<?= e((string) $ticket['protocol']) ?>">
                    <input type="hidden" name="email" value="<?= e((string) $ticket['email']) ?>">
                    <?php if ($tokenValue !== ''): ?>
                        <input type="hidden" name="token" value="<?= $tokenValue ?>">
                    <?php endif; ?>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.new_message">Mensagem</span>
                        <textarea required name="message" rows="4" class="form-input" minlength="3"></textarea>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.attachments">Anexos (fotos / PDF)</span>
                        <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/*,application/pdf" class="form-input">
                    </label>
                    <button type="submit" class="btn btn-primary" data-i18n="common.submit">Enviar</button>
                </form>
            </section>
        </article>
    <?php endif; ?>
</section>
