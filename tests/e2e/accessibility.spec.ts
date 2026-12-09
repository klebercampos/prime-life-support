import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { credentials, loginStaff } from './helpers';

test.describe('Acessibilidade (axe)', () => {
  test('home pública', async ({ page }) => {
    await page.goto('/');
    const results = await new AxeBuilder({ page }).analyze();
    expect(results.violations, JSON.stringify(results.violations, null, 2)).toEqual([]);
  });

  test('login da equipe', async ({ page }) => {
    await page.goto('/?route=auth/login');
    const results = await new AxeBuilder({ page }).analyze();
    expect(results.violations, JSON.stringify(results.violations, null, 2)).toEqual([]);
  });

  test('painel após login', async ({ page }) => {
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto('/?route=admin/dashboard');
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze();
    expect(results.violations, JSON.stringify(results.violations, null, 2)).toEqual([]);
  });
});
