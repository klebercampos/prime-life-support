import { test, expect } from '@playwright/test';
import {
  MODULE,
  TECHNIQUE,
  acceptConfirms,
  annotate,
  credentials,
  loginStaff,
  onlyDesktop,
} from './helpers';

test.describe('Painel de atendimento', () => {
  test.beforeEach(({}, testInfo) => {
    onlyDesktop(testInfo);
  });

  test('filtra a fila e lê os indicadores sem listar não confirmados', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.e2e);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto('/?route=admin');
    await expect(page.locator('.metric-grid')).toBeVisible();
    await expect(page.getByRole('link', { name: /Sem responsável/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Com RMA aguardando/ })).toBeVisible();

    await page.locator('form.dashboard-filters input[name="q"]').fill(creds.tickets.unlisted.protocol);
    await page.locator('form.dashboard-filters button[type="submit"]').click();
    await expect(page.locator('body')).not.toContainText(creds.tickets.unlisted.protocol);

    await page.goto('/?route=admin');
    await page.locator('select[name="status"]').selectOption('open');
    await page.locator('form.dashboard-filters input[name="q"]').fill(creds.open_protocol ?? '');
    await page.locator('form.dashboard-filters button[type="submit"]').click();
    await expect(page.locator('body')).toContainText(creds.open_protocol ?? '');

    await page.getByRole('link', { name: /Com RMA aguardando/ }).click();
    await expect(page).toHaveURL(/queue=rma/);
    await expect(page.locator('body')).toContainText(creds.tickets.waiting_rma.protocol);

    await page.getByRole('link', { name: /Sem responsável/ }).click();
    await expect(page).toHaveURL(/queue=unassigned/);
  });

  test('assume um chamado aberto', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.state);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto(`/?route=admin/ticket&id=${creds.tickets.claim.id}`);
    await expect(page.locator('body')).toContainText(creds.tickets.claim.protocol);
    await page.locator('form[action="/?route=admin/claim"] button[type="submit"]').click();
    await expect(page.locator('body')).toContainText('Você assumiu o chamado.');
  });

  test('resposta pública aparece ao participante e a nota interna não', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.e2e);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto(`/?route=admin/ticket&id=${creds.tickets.reply.id}`);

    await page.locator('form.composer-reply textarea[name="message"]').fill(creds.public_reply);
    await page.locator('form.composer-reply button[type="submit"]').click();
    await expect(page.locator('body')).toContainText('Resposta enviada.');
    await expect(page.locator('body')).toContainText(creds.public_reply);

    await page.locator('label[for="composer-note"]').click();
    await page.locator('form.composer-note textarea[name="message"]').fill(creds.internal_note);
    await page.locator('form.composer-note button[type="submit"]').click();
    await expect(page.locator('body')).toContainText('Nota interna salva.');
    await expect(page.locator('body')).toContainText(creds.internal_note);

    await page.context().clearCookies();
    await page.goto(`/?route=access/enter&token=${encodeURIComponent(creds.magic_reply.token)}`);
    await expect(page).not.toHaveURL(/token=/);
    await expect(page.locator('body')).toContainText(creds.public_reply);
    await expect(page.locator('body')).not.toContainText(creds.internal_note);
  });

  test('transfere o responsável do chamado', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.state);
    const creds = credentials();
    await loginStaff(page, creds.admin_email, creds.admin_password);
    await page.goto(`/?route=admin/ticket&id=${creds.tickets.transfer.id}`);
    await page.locator('#assigned_user_id').selectOption({ label: 'QA Agent' });
    await page.locator('form.ticket-assign button[type="submit"]').click();
    await expect(page.locator('body')).toContainText('Responsável atualizado.');
    await expect(page.locator('#assigned_user_id')).toHaveValue(String(creds.agent_id));
  });

  test('mescla chamados e desfaz a mesclagem', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.state);
    const creds = credentials();
    acceptConfirms(page);
    await loginStaff(page, creds.admin_email, creds.admin_password);
    await page.goto(`/?route=admin/ticket&id=${creds.tickets.merge_source.id}`);
    await page.locator('summary', { hasText: 'Mesclar' }).click();
    await page.locator('form[action="/?route=admin/merge"] input[name="other_protocol"]').fill(creds.tickets.merge_target.protocol);
    await page.locator('form[action="/?route=admin/merge"] input[value="current"]').check();
    await page.locator('form[action="/?route=admin/merge"] button[type="submit"]').click();
    await expect(page.locator('body')).toContainText('Chamados mesclados.');

    await page.locator('label[for="tab-participants"]').click();
    await page.locator('form[action="/?route=admin/merge/undo"] button[type="submit"]').first().click();
    await expect(page.locator('body')).toContainText('Mesclagem desfeita.');
  });
});
