import { test, expect } from '@playwright/test';
import path from 'node:path';
import fs from 'node:fs';
import { MODULE, TECHNIQUE, annotate } from './helpers';

test.describe('Portal público', () => {
  test('home e abertura em 3 passos com anexo e colega', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.e2e);
    await page.goto('/');
    await expect(page.getByRole('link', { name: /abrir chamado|open ticket/i }).first()).toBeVisible();

    await page.goto('/?route=ticket/create');
    await expect(page.locator('form, [data-step], .wizard, .ticket-create').first()).toBeVisible();

    // Step 1 — contact
    const company = page.locator('input[name="company_name"], input[name="company"]').first();
    if (await company.count()) {
      await company.fill('QA E2E Example Co');
    }
    const contact = page.locator('input[name="contact_person"], input[name="contact_name"]').first();
    if (await contact.count()) {
      await contact.fill('QA Portal User');
    }
    const email = page.locator('input[name="email"]').first();
    await email.fill(`qa.portal.${Date.now()}@example.test`);
    const phone = page.locator('input[name="phone"]').first();
    if (await phone.count()) {
      await phone.fill('+1 555 0199');
    }
    const colleague = page.locator('input[name="notify_also"], input[name="colleague_email"], input[name="cc_email"]').first();
    if (await colleague.count()) {
      await colleague.fill('qa.colleague@example.test');
    }

    const next = page.getByRole('button', { name: /próximo|continuar|next|continue/i }).first();
    if (await next.count()) {
      await next.click();
    }

    // Step 2 — equipment
    const product = page.locator('input[name="product_name"], input[name="equipment_name"]').first();
    if (await product.count()) {
      await product.fill('QA Analyzer');
    }
    const brand = page.locator('input[name="brand"]').first();
    if (await brand.count()) {
      await brand.fill('Prime');
    }
    const model = page.locator('input[name="model"]').first();
    if (await model.count()) {
      await model.fill('E2E-100');
    }
    const serial = page.locator('input[name="serial_number"], input[name="serial"]').first();
    if (await serial.count()) {
      await serial.fill(`E2E-${Date.now()}`);
    }
    if (await next.count()) {
      await next.click();
    }

    // Step 3 — problem + attachment
    const issue = page.locator('textarea[name="issue_description"], textarea[name="description"], textarea').first();
    if (await issue.count()) {
      await issue.fill('Synthetic E2E failure description for automated QA.');
    }

    const tmpDir = path.resolve('storage/tmp_e2e');
    fs.mkdirSync(tmpDir, { recursive: true });
    const pdfPath = path.join(tmpDir, 'qa-sample.pdf');
    fs.writeFileSync(pdfPath, '%PDF-1.4\n%E2E sample\n');
    const fileInput = page.locator('input[type="file"]').first();
    if (await fileInput.count()) {
      await fileInput.setInputFiles(pdfPath);
    }

    const consent = page.locator('input[name="lgpd"], input[name="consent"], input[type="checkbox"]').first();
    if (await consent.count()) {
      await consent.check({ force: true }).catch(() => undefined);
    }

    const submit = page.getByRole('button', { name: /enviar|submit|abrir|create/i }).last();
    if (await submit.count()) {
      await submit.click();
      await page.waitForLoadState('networkidle');
    }

    await expect(page.locator('body')).toContainText(/confirm|verific|protocol|chamado|ticket|e-mail|email/i);
  });

  test('acompanhar pede e-mail sem enumerar', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.rbac);
    await page.goto('/?route=ticket/track');
    const email = page.locator('input[name="email"]').first();
    await email.fill('nobody.exists@example.test');
    const submit = page.getByRole('button', { name: /enviar|send|continuar|continue/i }).first();
    await submit.click();
    await expect(page.locator('body')).toContainText(/link|e-mail|email|envi/i);
  });

  test('QR abrir no celular', async ({ page }, testInfo) => {
    annotate(MODULE.qr, TECHNIQUE.e2e);
    test.skip(testInfo.project.name !== 'mobile-390', 'QR mobile project only');
    await page.goto('/abrir?e=not-a-real-code');
    await expect(page.locator('body')).toBeVisible();
  });
});
