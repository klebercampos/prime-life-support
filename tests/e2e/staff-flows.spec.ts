import { test, expect } from '@playwright/test';
import { MODULE, TECHNIQUE, annotate, credentials, loginStaff, switchLanguage } from './helpers';

test.describe('Fluxos da equipe', () => {
  test('login, painel, idioma e viewport', async ({ page }, testInfo) => {
    annotate(MODULE.rbac, TECHNIQUE.e2e);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto('/?route=admin/dashboard');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.locator('a[href*="route=auth/login"]')).toHaveCount(0);

    await switchLanguage(page, 'en-US');
    await expect(page.locator('html')).toBeVisible();
    await switchLanguage(page, 'pt-BR');

    const size = page.viewportSize();
    if (testInfo.project.name === 'mobile-390') {
      expect(size?.width).toBe(390);
    } else {
      expect(size?.width).toBe(1280);
    }
  });

  test('finance acessa área autenticada', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.rbac);
    const creds = credentials();
    await loginStaff(page, creds.finance_email, creds.finance_password);
    await page.goto('/?route=admin/dashboard');
    await expect(page.locator('body')).toBeVisible();
    await expect(page).not.toHaveURL(/route=auth\/login/);
  });

  test('painel exige login', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.rbac);
    await page.goto('/?route=admin');
    await expect(page.locator('input[name="email"]')).toBeVisible();
    await expect(page.locator('input[name="password"]')).toBeVisible();
    await expect(page).toHaveURL(/route=(auth\/)?login/);
  });
});
