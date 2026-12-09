import { test, expect } from '@playwright/test';
import { MODULE, TECHNIQUE, annotate, credentials, loginStaff, onlyMobile } from './helpers';

test.use({ viewport: { width: 390, height: 844 } });

test.describe('QR e etiqueta no celular', () => {
  test.beforeEach(({}, testInfo) => {
    onlyMobile(testInfo);
  });

  test('abre pelo adesivo e avisa duplicidade sem histórico', async ({ page }) => {
    annotate(MODULE.qr, TECHNIQUE.e2e);
    const creds = credentials();
    const size = page.viewportSize();
    expect(size?.width).toBe(390);
    expect(size?.height).toBe(844);

    await page.goto(`/abrir?e=${creds.equipment.open_code}`);
    await expect(page.locator('input[name="product_name"]')).toHaveValue(creds.equipment.product_name);
    await expect(page.locator('input[name="serial_number"]')).toHaveValue(creds.equipment.open_serial);
    await expect(page.locator('body')).toContainText('Já existe um chamado em aberto para este equipamento');
    await expect(page.locator('body')).not.toContainText(creds.equipment.secret_protocol);
    await expect(page.locator('body')).not.toContainText(creds.equipment.secret_text);
  });

  test('código inválido e código revogado devolvem a mesma ausência', async ({ page }) => {
    annotate(MODULE.qr, TECHNIQUE.rbac);
    const creds = credentials();
    const missing = 'Não foi possível localizar o equipamento.';

    await page.goto('/abrir?e=not-a-real-code');
    await expect(page.locator('body')).toContainText(missing);
    await expect(page.locator('body')).not.toContainText(creds.equipment.open_serial);
    const unknown = await page.locator('body').innerText();

    await page.goto(`/abrir?e=${creds.equipment.revoked_code}`);
    await expect(page.locator('body')).toContainText(missing);
    await expect(page.locator('body')).not.toContainText(creds.equipment.open_serial);
    await expect(page.locator('body')).not.toContainText(creds.equipment.secret_text);
    expect(await page.locator('body').innerText()).toBe(unknown);
  });

  test('gera etiqueta PDF do equipamento', async ({ page }) => {
    annotate(MODULE.qr, TECHNIQUE.e2e);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto(`/?route=admin/equipment&id=${creds.equipment.label_id}`);
    await expect(page.locator('body')).toContainText(creds.equipment.clean_serial);

    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Gerar etiqueta' }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/\.pdf$/i);
    const saved = await download.path();
    expect(saved).toBeTruthy();
  });
});
