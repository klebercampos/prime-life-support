<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var array<string, string> $old */
/** @var ?array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $messages */
/** @var list<array<string, mixed>> $attachments */
/** @var mixed $flashMessage */

$errors = $errors ?? [];
$old = $old ?? [];
$ticket = $ticket ?? null;
$messages = $messages ?? [];
$attachments = $attachments ?? [];
$protocolValue = e($old['protocol'] ?? ($_GET['protocol'] ?? ''));
$emailValue = e($old['email'] ?? ($_GET['email'] ?? ''));
?>
<section class="space-y-6">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900" data-i18n="client.track_title">Acompanhar Chamado</h1>
        <p class="mt-1 text-slate-600" data-i18n="client.track_subtitle">Informe o protocolo e o e-mail para consultar o status.</p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flashMessage): ?>
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-i18n="client.message_sent">Mensagem enviada com sucesso.</div>
    <?php endif; ?>

    <form method="post" action="/?route=ticket/lookup" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.protocol">Protocolo</span>
                <input required name="protocol" value="<?= $protocolValue ?>" placeholder="PLS-2026-1001" class="form-input font-mono" data-i18n="client.protocol_placeholder" data-i18n-attr="placeholder">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.email">E-mail</span>
                <input required type="email" name="email" value="<?= $emailValue ?>" class="form-input">
            </label>
        </div>
        <div class="mt-4">
            <button type="submit" class="rounded bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800" data-i18n="common.search">Buscar</button>
        </div>
    </form>

    <?php if ($ticket !== null): ?>
        <article class="space-y-6 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.protocol">Protocolo</p>
                    <h2 class="font-mono text-xl font-semibold text-slate-900"><?= e((string) $ticket['protocol']) ?></h2>
                    <p class="mt-1 text-sm text-slate-600"><?= e((string) $ticket['company_name']) ?> — <?= e((string) $ticket['contact_person']) ?></p>
                </div>
                <div class="text-right">
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="common.status">Status</p>
                    <span class="status-pill" data-i18n="status.<?= e((string) $ticket['status']) ?>"><?= e((string) $ticket['status']) ?></span>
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
                                        <time datetime="<?= e((string) $msg['created_at']) ?>"><?= e((string) $msg['created_at']) ?></time>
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
                                <a class="text-sky-700 hover:underline" href="/<?= e(ltrim((string) $file['file_path'], '/')) ?>" target="_blank" rel="noopener">
                                    <?= e((string) $file['file_name']) ?>
                                </a>
                                <span class="text-slate-400">· <?= e((string) $file['uploaded_at']) ?></span>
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
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.new_message">Mensagem</span>
                        <textarea required name="message" rows="4" class="form-input" minlength="3"></textarea>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.attachments">Anexos (fotos / PDF)</span>
                        <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/*,application/pdf" class="form-input file:mr-3 file:rounded file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-sm file:text-white">
                    </label>
                    <button type="submit" class="rounded bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800" data-i18n="common.submit">Enviar</button>
                </form>
            </section>
        </article>
    <?php endif; ?>
</section>
