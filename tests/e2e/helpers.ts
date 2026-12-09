import fs from 'node:fs';
import path from 'node:path';
import { expect, type Page } from '@playwright/test';

export type E2eCredentials = {
  admin_email: string;
  admin_password: string;
  agent_email: string;
  agent_password: string;
  finance_email: string;
  finance_password: string;
  customer_email: string;
  open_protocol?: string;
  open_ticket_id?: number;
  dup_protocol?: string;
  dup_ticket_id?: number;
};

export function credentials(): E2eCredentials {
  const file = path.resolve('storage/e2e-credentials.json');
  if (!fs.existsSync(file)) {
    throw new Error('Missing storage/e2e-credentials.json — run scripts/seed_e2e.php first');
  }
  return JSON.parse(fs.readFileSync(file, 'utf8')) as E2eCredentials;
}

export async function loginStaff(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/?route=auth/login');
  await page.locator('input[name="email"]').fill(email);
  await page.locator('input[name="password"]').fill(password);
  await page.locator('button[type="submit"]').click();
  await expect(page).not.toHaveURL(/route=auth\/login/);
}

export async function switchLanguage(page: Page, locale: 'pt-BR' | 'en-US'): Promise<void> {
  const link = page.locator(`[data-lang="${locale}"], a[href*="lang=${locale}"], button[data-locale="${locale}"]`).first();
  if (await link.count()) {
    await link.click();
    return;
  }
  await page.context().addCookies([
    {
      name: 'pls_lang',
      value: locale,
      url: process.env.E2E_BASE_URL || 'http://127.0.0.1:8765',
    },
  ]);
  await page.reload();
}
