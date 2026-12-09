import fs from 'node:fs';
import path from 'node:path';
import { expect, test, type Page, type TestInfo } from '@playwright/test';

export const MODULE = {
  portal: 'Portal',
  qr: 'QR/Equipamentos',
  tickets: 'Tickets',
  rma: 'RMA',
  rbac: 'Usuários/RBAC',
  notifications: 'Notificações',
} as const;

export const TECHNIQUE = {
  state: 'Transição de Estado',
  boundary: 'Valor Limite',
  rbac: 'RBAC/Segurança',
  e2e: 'E2E',
  a11y: 'Acessibilidade',
} as const;

export type TicketRef = {
  id: number;
  protocol: string;
  email?: string;
  status_code?: string;
  rma_status?: string;
};

export type RmaRef = {
  id: number;
  number: string;
  ticket_id: number;
  status: string;
};

export type E2eCredentials = {
  admin_email: string;
  admin_password: string;
  admin_id?: number;
  agent_email: string;
  agent_password: string;
  agent_id?: number;
  finance_email: string;
  finance_password: string;
  finance_id?: number;
  finance_only_email: string;
  finance_only_password: string;
  distributor_email: string;
  distributor_password: string;
  customer_email: string;
  colleague_email?: string;
  open_protocol?: string;
  open_ticket_id?: number;
  dup_protocol?: string;
  dup_ticket_id?: number;
  verify: { email: string; code: string; protocol: string; ticket_id: number };
  magic_open: { token: string; email: string; protocol: string; ticket_id: number };
  magic_reply: { token: string; email: string; protocol: string; ticket_id: number };
  equipment: {
    open_code: string;
    open_serial: string;
    open_id: number;
    clean_code: string;
    clean_serial: string;
    clean_id: number;
    revoked_code: string;
    label_id: number;
    secret_protocol: string;
    secret_text: string;
    product_name: string;
  };
  orgs: {
    direct_id: number;
    direct_name: string;
    distributor_id: number;
    distributor_name: string;
  };
  tickets: Record<string, TicketRef>;
  rma: Record<string, RmaRef>;
  public_reply: string;
  internal_note: string;
  other_secret: string;
};

export function credentials(): E2eCredentials {
  const file = path.resolve('storage/e2e-credentials.json');
  if (!fs.existsSync(file)) {
    throw new Error('Missing storage/e2e-credentials.json — run scripts/seed_e2e.php first');
  }
  return JSON.parse(fs.readFileSync(file, 'utf8')) as E2eCredentials;
}

export function annotate(moduleName: string, technique: string): void {
  test.info().annotations.push(
    { type: 'Módulo', description: moduleName },
    { type: 'Técnica de Teste', description: technique },
  );
}

export function onlyDesktop(testInfo: TestInfo): void {
  test.skip(testInfo.project.name !== 'desktop-1280', 'Executado no projeto desktop-1280');
}

export function onlyMobile(testInfo: TestInfo): void {
  test.skip(testInfo.project.name !== 'mobile-390', 'Executado no projeto mobile-390');
}

export async function loginStaff(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/?route=auth/login');
  await page.locator('input[name="email"]').fill(email);
  await page.locator('input[name="password"]').fill(password);
  await page.locator('button[type="submit"]').click();
  await expect(page).not.toHaveURL(/route=auth\/login/);
}

export async function switchLanguage(page: Page, locale: 'pt-BR' | 'en-US'): Promise<void> {
  const buttons = page.locator(`button[data-set-lang="${locale}"]`);
  const count = await buttons.count();
  for (let index = 0; index < count; index += 1) {
    const button = buttons.nth(index);
    if (await button.isVisible()) {
      await button.click();
      await page.waitForLoadState('domcontentloaded');
      return;
    }
  }
  const summary = page.locator('details.user-menu > summary');
  if (await summary.count()) {
    await summary.click();
    await buttons.first().click();
    await page.waitForLoadState('domcontentloaded');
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

export function acceptConfirms(page: Page): void {
  page.on('dialog', (dialog) => {
    void dialog.accept();
  });
}

export async function fillPortalContact(
  page: Page,
  fields: { company: string; contact: string; email: string; phone: string },
): Promise<void> {
  await page.locator('#company_name').fill(fields.company);
  await page.locator('#contact_person').fill(fields.contact);
  await page.locator('#email').fill(fields.email);
  await page.locator('#phone_national').fill(fields.phone);
  await page.locator('[data-portal-step="1"] [data-step-next]').click();
}

export async function fillPortalEquipment(
  page: Page,
  fields: { product: string; brand: string; model: string; serial: string; origin?: string },
): Promise<void> {
  await page.locator('#product_name').fill(fields.product);
  await page.locator('#brand').fill(fields.brand);
  await page.locator('#model').fill(fields.model);
  await page.locator('#serial_number').fill(fields.serial);
  await page.locator('#purchase_origin').selectOption(fields.origin ?? 'Outros');
  await page.locator('[data-portal-step="2"] [data-step-next]').click();
}

export async function fillPortalProblem(
  page: Page,
  fields: { issue: string; file?: string; colleagues?: string },
): Promise<void> {
  await page.locator('#category').selectOption('operation');
  await page.locator('#urgency').selectOption('normal');
  await page.locator('#issue_description').fill(fields.issue);
  if (fields.file) {
    await page.locator('input[type="file"]').setInputFiles(fields.file);
  }
  if (fields.colleagues) {
    await page.locator('textarea[name="also_notify"]').fill(fields.colleagues);
  }
  await page.locator('#privacy_ok').check();
}

export async function submitPortal(page: Page): Promise<void> {
  // PortalGuard recusa envio nos primeiros 3 segundos depois de abrir o formulário.
  await page.waitForTimeout(3500);
  await page.locator('#portal-open button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
}
