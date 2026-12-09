import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { MODULE, TECHNIQUE, annotate, credentials, loginStaff, onlyDesktop } from './helpers';

async function audit(page: import('@playwright/test').Page) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa'])
    .disableRules(['color-contrast'])
    .analyze();
  return results.violations.filter((item) => item.impact === 'critical' || item.impact === 'serious');
}

const STAFF_ROUTES = [
  '/?route=admin',
  '/?route=admin/users',
  '/?route=admin/organizations',
  '/?route=admin/notifications',
  '/?route=admin/equipment',
  '/?route=rma/create&ticket_id=1',
];

test.describe('RBAC, segurança e acessibilidade', () => {
  test.beforeEach(({}, testInfo) => {
    onlyDesktop(testInfo);
  });

  test('bloqueia rotas da equipe sem login', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.rbac);
    for (const route of STAFF_ROUTES) {
      await page.goto(route);
      await expect(page).toHaveURL(/route=auth\/login/);
    }
  });

  test('distribuidor fica no próprio portal e não vê chamado de outro cliente', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.rbac);
    const creds = credentials();
    await loginStaff(page, creds.distributor_email, creds.distributor_password);
    await page.goto('/?route=admin');
    await expect(page).toHaveURL(/route=admin$/);
    await expect(page.getByRole('heading', { name: 'Chamados autorizados' })).toBeVisible();

    await page.goto('/?route=admin/users');
    await expect(page).not.toHaveURL(/admin\/users/);
    await expect(page.getByRole('heading', { name: 'Usuários da equipe' })).toHaveCount(0);

    await page.goto('/?route=admin/organizations');
    await expect(page).not.toHaveURL(/admin\/organizations/);
    await expect(page.getByRole('heading', { name: 'Organizações' })).toHaveCount(0);

    await page.goto(`/?route=rma/create&ticket_id=${creds.tickets.distributor.id}`);
    await expect(page).not.toHaveURL(/rma\/create/);

    await page.goto(`/?route=admin/ticket&id=${creds.tickets.distributor.id}`);
    await expect(page.locator('body')).toContainText(creds.tickets.distributor.protocol);

    await page.goto(`/?route=admin/ticket&id=${creds.tickets.other.id}`);
    await expect(page.locator('body')).not.toContainText(creds.other_secret);
    await expect(page.locator('body')).not.toContainText(creds.tickets.other.protocol);
  });

  test('finance sem operação não administra usuários nem organizações', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.rbac);
    const creds = credentials();
    await loginStaff(page, creds.finance_only_email, creds.finance_only_password);

    await page.goto('/?route=admin/users');
    await expect(page).not.toHaveURL(/admin\/users/);
    await expect(page.getByRole('heading', { name: 'Usuários da equipe' })).toHaveCount(0);

    await page.goto('/?route=admin/organizations');
    await expect(page).not.toHaveURL(/admin\/organizations/);

    await page.goto(`/?route=rma/create&ticket_id=${creds.tickets.rma_issue.id}`);
    await expect(page).not.toHaveURL(/rma\/create/);

    await page.goto(`/?route=rma/print&id=${creds.rma.received.id}`);
    await expect(page.locator('select[name="credit_issued"]')).toBeVisible();
  });

  test('buscas absorvem XSS e SQL injection sem vazar a fila', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.rbac);
    const creds = credentials();
    let xss = false;
    page.on('dialog', async (dialog) => {
      xss = true;
      await dialog.dismiss();
    });

    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto('/?route=admin');
    await page.locator('form.dashboard-filters input[name="q"]').fill('<script>alert(1)</script>');
    await page.locator('form.dashboard-filters button[type="submit"]').click();
    await expect(page.locator('h1')).toContainText('Painel');
    expect(await page.content()).not.toContain('<script>alert(1)</script>');
    expect(xss).toBe(false);

    await page.locator('form.dashboard-filters input[name="q"]').fill("' OR 1=1 --");
    await page.locator('form.dashboard-filters button[type="submit"]').click();
    await expect(page.locator('body')).not.toContainText('SQLSTATE');
    await expect(page.locator('body')).not.toContainText(creds.tickets.unlisted.protocol);

    await page.goto('/?route=admin/equipment');
    await page.locator('#equipment-serial').fill('%; DROP TABLE');
    await page.locator('form[role="search"] button[type="submit"]').click();
    await expect(page.locator('body')).not.toContainText('SQLSTATE');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  });

  test('admin abre notificações', async ({ page }) => {
    annotate(MODULE.notifications, TECHNIQUE.e2e);
    const creds = credentials();
    await loginStaff(page, creds.admin_email, creds.admin_password);
    await page.goto('/?route=admin/notifications');
    await expect(page.getByRole('heading', { name: 'Notificações por e-mail' })).toBeVisible();
  });

  test('finance e distribuidor não gerenciam notificações', async ({ page }) => {
    annotate(MODULE.notifications, TECHNIQUE.rbac);
    const creds = credentials();
    await loginStaff(page, creds.finance_only_email, creds.finance_only_password);
    await page.goto('/?route=admin/notifications');
    await expect(page).not.toHaveURL(/admin\/notifications/);
    await expect(page.getByRole('heading', { name: 'Notificações por e-mail' })).toHaveCount(0);

    await page.context().clearCookies();
    await loginStaff(page, creds.distributor_email, creds.distributor_password);
    await page.goto('/?route=admin/notifications');
    await expect(page).not.toHaveURL(/admin\/notifications/);
    await expect(page.getByRole('heading', { name: 'Notificações por e-mail' })).toHaveCount(0);
  });

  test('axe na home pública', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.a11y);
    await page.goto('/');
    const results = await audit(page);
    expect(results, JSON.stringify(results, null, 2)).toEqual([]);
  });

  test('axe no login da equipe', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.a11y);
    await page.goto('/?route=auth/login');
    const results = await audit(page);
    expect(results, JSON.stringify(results, null, 2)).toEqual([]);
  });

  test('axe no painel após login', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.a11y);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto('/?route=admin');
    const results = await audit(page);
    expect(results, JSON.stringify(results, null, 2)).toEqual([]);
  });

  test('axe no formulário de abertura', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.a11y);
    await page.goto('/?route=ticket/create');
    const results = await audit(page);
    expect(results, JSON.stringify(results, null, 2)).toEqual([]);
  });
});
