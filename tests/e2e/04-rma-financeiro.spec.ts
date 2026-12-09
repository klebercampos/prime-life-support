import { test, expect } from '@playwright/test';
import { MODULE, TECHNIQUE, annotate, credentials, loginStaff, onlyDesktop } from './helpers';

async function prepareIssue(page: import('@playwright/test').Page): Promise<void> {
  const company = page.locator('#snapshot_company_name');
  if ((await company.inputValue()) === '') {
    await company.fill('E2E Cliente Direto Example');
  }
  await page.locator('select[name="item_reason_code[]"]').first().selectOption('5');
  await page.locator('select[name="item_action[]"]').first().selectOption('Repair');
  const description = page.locator('input[name="item_description[]"]').first();
  if ((await description.inputValue()) === '') {
    await description.fill('E2E Analyzer');
  }
}

test.describe('RMA e financeiro', () => {
  test.beforeEach(({}, testInfo) => {
    onlyDesktop(testInfo);
  });

  test('pré-visualiza REV-01 e emite o RMA', async ({ page }) => {
    annotate(MODULE.rma, TECHNIQUE.e2e);
    const creds = credentials();
    await loginStaff(page, creds.admin_email, creds.admin_password);
    await page.goto(`/?route=rma/create&ticket_id=${creds.tickets.rma_issue.id}`);
    await prepareIssue(page);
    await page.getByRole('button', { name: 'Pré-visualizar' }).click();
    await expect(page.locator('.rma-doc__rev')).toContainText('REV-01');
    await page.getByRole('button', { name: 'Confirmar e emitir' }).click();
    await expect(page).toHaveURL(/route=rma\/print/);
    await expect(page.locator('.rma-doc__rev')).toContainText('REV-01');
    await expect(page.locator('.rma-doc')).toContainText(creds.tickets.rma_issue.protocol);
  });

  test('agente muda o status do RMA e não aprova crédito', async ({ page }) => {
    annotate(MODULE.rma, TECHNIQUE.state);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto(`/?route=rma/print&id=${creds.rma.issued.id}`);
    await expect(page.locator('.rma-doc__rev')).toContainText('REV-01');
    await expect(page.locator('select[name="credit_issued"]')).toHaveCount(0);
    await page.locator('form[action="/?route=rma/lifecycle"] select[name="status"]').selectOption('in_transit');
    await page.locator('form[action="/?route=rma/lifecycle"] button[type="submit"]').click();
    await expect(page.locator('.alert-success')).toBeVisible();
    await expect(page.locator('form[action="/?route=rma/lifecycle"] select[name="status"]')).toHaveValue('in_transit');
  });

  test('perfil finance aprova o crédito do RMA', async ({ page }) => {
    annotate(MODULE.rma, TECHNIQUE.rbac);
    const creds = credentials();
    await loginStaff(page, creds.finance_email, creds.finance_password);
    await page.goto(`/?route=rma/print&id=${creds.rma.received.id}`);
    await expect(page.locator('.rma-doc__rev')).toContainText('REV-01');
    await page.locator('select[name="credit_issued"]').selectOption('Yes');
    await page.locator('input[name="credit_amount"]').fill('125.50');
    await page.locator('input[name="credit_date_issued"]').fill('2026-12-08');
    await page.locator('textarea[name="financial_comments"]').fill('Aprovação sintética E2E do crédito.');
    await page.locator('form[action="/?route=rma/lifecycle"] button[type="submit"]').click();
    await expect(page.locator('.alert-success')).toBeVisible();
    await expect(page.locator('select[name="credit_issued"]')).toHaveValue('Yes');
    await expect(page.locator('input[name="credit_amount"]')).toHaveValue('125.50');
  });
});
