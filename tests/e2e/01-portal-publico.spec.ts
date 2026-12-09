import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import {
  MODULE,
  TECHNIQUE,
  annotate,
  credentials,
  fillPortalContact,
  fillPortalEquipment,
  fillPortalProblem,
  onlyDesktop,
  submitPortal,
} from './helpers';

const UPLOAD_LIMIT = 5 * 1024 * 1024;

function writeSample(name: string, body: Buffer | string): string {
  const dir = path.resolve('storage/tmp_e2e');
  fs.mkdirSync(dir, { recursive: true });
  const file = path.join(dir, name);
  fs.writeFileSync(file, body);
  return file;
}

test.describe('Portal público', () => {
  test.beforeEach(({}, testInfo) => {
    onlyDesktop(testInfo);
  });

  test('abertura em 3 passos com anexo válido e colega', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.e2e);
    const creds = credentials();
    const pdf = writeSample('qa-valid.pdf', '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n');
    const email = `qa.portal.${Date.now()}@example.test`;

    await page.goto('/?route=ticket/create');
    await expect(page.locator('#portal-open')).toBeVisible();
    await fillPortalContact(page, {
      company: 'QA E2E Example Co',
      contact: 'QA Portal User',
      email,
      phone: '11987654321',
    });
    await fillPortalEquipment(page, {
      product: 'QA Analyzer',
      brand: 'Prime',
      model: 'E2E-100',
      serial: `E2E-PORTAL-${Date.now()}`,
    });
    await fillPortalProblem(page, {
      issue: 'Falha sintética do portal E2E com anexo PDF válido.',
      file: pdf,
      colleagues: creds.colleague_email ?? 'qa.colleague@example.test',
    });
    await submitPortal(page);

    await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toBeVisible();
    await expect(page.locator('body')).not.toContainText(creds.colleague_email ?? 'qa.colleague@example.test');
  });

  test('rejeita upload com extensão executável', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.boundary);
    const php = writeSample('evil.php', '<?php echo "no";');
    await page.goto('/?route=ticket/create');
    await fillPortalContact(page, {
      company: 'QA E2E Example Co',
      contact: 'QA Portal User',
      email: `qa.php.${Date.now()}@example.test`,
      phone: '11987654321',
    });
    await fillPortalEquipment(page, {
      product: 'QA Analyzer',
      brand: 'Prime',
      model: 'E2E-100',
      serial: `E2E-PHP-${Date.now()}`,
    });
    await fillPortalProblem(page, {
      issue: 'Tentativa de anexo com tipo não permitido no limite da allowlist.',
      file: php,
    });
    await submitPortal(page);

    await expect(page.locator('#portal-errors, .alert-error').first()).toContainText(/JPG, PNG, GIF, WEBP ou PDF/i);
    await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toHaveCount(0);
  });

  test('rejeita anexo um byte acima de 5 MB', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.boundary);
    test.setTimeout(180_000);
    const over = Buffer.alloc(UPLOAD_LIMIT + 1, 0x20);
    over.write('%PDF-1.4\n');
    const file = writeSample('over-limit.pdf', over);

    await page.goto('/?route=ticket/create');
    await fillPortalContact(page, {
      company: 'QA E2E Example Co',
      contact: 'QA Portal User',
      email: `qa.big.${Date.now()}@example.test`,
      phone: '11987654321',
    });
    await fillPortalEquipment(page, {
      product: 'QA Analyzer',
      brand: 'Prime',
      model: 'E2E-100',
      serial: `E2E-BIG-${Date.now()}`,
    });
    await fillPortalProblem(page, {
      issue: 'Anexo no valor limite superior da validação de upload.',
      file,
    });
    await submitPortal(page);

    await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toHaveCount(0);
    await expect(page.locator('body')).toContainText(/5 MB|anexo|não foi possível receber/i);
  });

  test('confirma chamado com código de 6 dígitos', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.state);
    const creds = credentials();
    await page.goto('/?route=access/verify');
    await page.locator('form[action="/?route=access/verify"] input[type="email"]').fill(creds.verify.email);
    await page.locator('form[action="/?route=access/verify"] input[name="code"]').fill(creds.verify.code);
    await page.locator('form[action="/?route=access/verify"] button[type="submit"]').click();
    await expect(page.getByRole('heading', { name: 'Chamado confirmado' })).toBeVisible();
    await expect(page.getByText('Seu e-mail foi confirmado e o chamado entrou na fila.')).toBeVisible();
    await expect(page.locator('#portal-protocol')).toHaveText(creds.verify.protocol);
  });

  test('acompanha pelo link mágico sem manter o token na URL', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.e2e);
    const creds = credentials();
    await page.goto(`/?route=access/enter&token=${encodeURIComponent(creds.magic_open.token)}`);
    await expect(page).not.toHaveURL(/token=/);
    await expect(page.locator('body')).toContainText(creds.magic_open.protocol);
  });

  test('acompanhar responde igual para e-mail cadastrado e inexistente', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.rbac);
    const creds = credentials();
    const generic = /Se o e-mail estiver cadastrado, enviamos um link de acesso\./;

    await page.goto('/?route=ticket/track');
    await page.locator('input[name="email"]').fill('nobody.exists@example.test');
    await page.locator('form[action="/?route=ticket/lookup"] button[type="submit"]').click();
    await expect(page.locator('.alert-success')).toContainText(generic);
    const unknown = await page.locator('.alert-success').innerText();
    await expect(page.locator('body')).not.toContainText(creds.open_protocol ?? 'PLS-E2EOPEN01');

    await page.goto('/?route=ticket/track');
    await page.locator('input[name="email"]').fill(creds.customer_email);
    await page.locator('input[name="protocol"]').fill(creds.open_protocol ?? '');
    await page.locator('form[action="/?route=ticket/lookup"] button[type="submit"]').click();
    await expect(page.locator('.alert-success')).toHaveText(unknown);
    await expect(page.locator('body')).not.toContainText(creds.internal_note);
  });

  test('alterna idioma pt-BR e en-US', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.e2e);
    await page.goto('/');
    await page.locator('button[data-set-lang="en-US"]').first().click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.getByRole('link', { name: 'Open Ticket' }).first()).toBeVisible();
    await page.locator('button[data-set-lang="pt-BR"]').first().click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'pt-BR');
    await expect(page.getByRole('link', { name: 'Abrir Chamado' }).first()).toBeVisible();
  });
});
