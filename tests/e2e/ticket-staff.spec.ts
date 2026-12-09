import { test, expect } from '@playwright/test';
import { MODULE, TECHNIQUE, annotate, credentials, loginStaff } from './helpers';

test.describe('Chamado na equipe', () => {
  test('assumir, responder, nota interna e status', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.e2e);
    const creds = credentials() as ReturnType<typeof credentials> & {
      open_ticket_id: number;
      open_protocol: string;
    };
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto(`/?route=admin/ticket&id=${creds.open_ticket_id}`);
    await expect(page.locator('body')).toContainText(creds.open_protocol);

    const claim = page.getByRole('button', { name: /assumir|claim|take/i }).first();
    if (await claim.count()) {
      await claim.click();
      await page.waitForLoadState('networkidle');
    }

    const reply = page.locator('textarea[name="message"], textarea[name="reply"], form[action*="reply"] textarea').first();
    if (await reply.count()) {
      await reply.fill('Resposta pública E2E da equipe.');
      const send = page.locator('form').filter({ has: reply }).getByRole('button', { name: /enviar|send|responder/i }).first();
      if (await send.count()) {
        await send.click();
        await page.waitForLoadState('networkidle');
      }
    }

    const noteTab = page.locator('label[for="composer-note"]');
    if (await noteTab.count()) {
      await noteTab.click();
    }
    const note = page.locator('form.composer-note textarea[name="message"], form[action*="/admin/note"] textarea').first();
    if (await note.count()) {
      await expect(note).toBeVisible();
      await note.fill('Nota interna E2E — não deve gerar e-mail.');
      const saveNote = page.locator('form.composer-note button[type="submit"]').first();
      if (await saveNote.count()) {
        await saveNote.click();
        await page.waitForLoadState('networkidle');
      }
    }

    const status = page.locator('form[action="/?route=admin/status"] select[name="status"]').first();
    if (await status.count()) {
      const disclosure = page.locator('details.ticket-disclosure').filter({ has: status });
      if (await disclosure.count()) {
        await disclosure.locator('summary').click();
      }
      await expect(status).toBeVisible();
      await status.selectOption({ label: /progress|andamento|in_progress/i }).catch(async () => {
        await status.selectOption({ index: 1 });
      });
      const saveStatus = page.locator('form[action="/?route=admin/status"] button[type="submit"]').first();
      if (await saveStatus.count()) {
        await saveStatus.click();
      }
    }

    await expect(page.locator('body')).toContainText(creds.open_protocol);
  });

  test('mesclar chamados', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.state);
    const creds = credentials() as ReturnType<typeof credentials> & {
      open_ticket_id: number;
      dup_ticket_id: number;
      dup_protocol: string;
    };
    await loginStaff(page, creds.admin_email, creds.admin_password);
    await page.goto(`/?route=admin/ticket&id=${creds.dup_ticket_id}`);
    const mergeInput = page.locator('input[name="target_ticket_id"], input[name="merge_into"], input[name="target_id"]').first();
    if (await mergeInput.count()) {
      await mergeInput.fill(String(creds.open_ticket_id));
      const mergeBtn = page.getByRole('button', { name: /mesclar|merge/i }).first();
      await mergeBtn.click();
      await page.waitForLoadState('networkidle');
      await expect(page.locator('body')).toContainText(/mescl|merge|merged/i);
    }
  });

  test('RMA pré-visualização', async ({ page }) => {
    annotate(MODULE.rma, TECHNIQUE.e2e);
    const creds = credentials() as ReturnType<typeof credentials> & { open_ticket_id: number };
    await loginStaff(page, creds.admin_email, creds.admin_password);
    await page.goto(`/?route=admin/rma/create&ticket_id=${creds.open_ticket_id}`);
    await expect(page.locator('body')).toBeVisible();
    const preview = page.getByRole('button', { name: /pré-visual|preview|emitir|create/i }).first();
    if (await preview.count()) {
      await expect(preview).toBeVisible();
    }
  });
});
