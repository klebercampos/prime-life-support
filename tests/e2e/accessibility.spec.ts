import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { MODULE, TECHNIQUE, annotate, credentials, loginStaff } from './helpers';

test.describe('Acessibilidade (axe)', () => {
  test('home pública', async ({ page }) => {
    annotate(MODULE.portal, TECHNIQUE.a11y);
    await page.goto('/');
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).disableRules(['color-contrast']).analyze();
    const blocking = results.violations.filter((item) => item.impact === 'critical' || item.impact === 'serious');
    expect(blocking, JSON.stringify(blocking, null, 2)).toEqual([]);
  });

  test('login da equipe', async ({ page }) => {
    annotate(MODULE.rbac, TECHNIQUE.a11y);
    await page.goto('/?route=auth/login');
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).disableRules(['color-contrast']).analyze();
    const blocking = results.violations.filter((item) => item.impact === 'critical' || item.impact === 'serious');
    expect(blocking, JSON.stringify(blocking, null, 2)).toEqual([]);
  });

  test('painel após login', async ({ page }) => {
    annotate(MODULE.tickets, TECHNIQUE.a11y);
    const creds = credentials();
    await loginStaff(page, creds.agent_email, creds.agent_password);
    await page.goto('/?route=admin/dashboard');
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).disableRules(['color-contrast']).analyze();
    const blocking = results.violations.filter((item) => item.impact === 'critical' || item.impact === 'serious');
    expect(blocking, JSON.stringify(blocking, null, 2)).toEqual([]);
  });
});
