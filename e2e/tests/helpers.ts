import AxeBuilder from '@axe-core/playwright';
import { expect, type Browser, type Locator, type Page, type TestInfo } from '@playwright/test';

/** Set by `dev.sh validate video` (see playwright.config.ts). */
const RECORDING = process.env.VALIDATE_VIDEO === '1';

const PHONE = { width: 390, height: 844 };

export const DEV_LOGIN = { username: 'Matheus', password: '123' };

/**
 * Full-page screenshot: a CI artifact (e2e/screenshots) or, with `dev.sh validate`,
 * part of the local report (SHOTS_DIR = validacao/<data>/screenshots).
 *
 * Every screen captured is also checked for accessibility, in the state it is in (errors
 * on display included). `audit: false` is for screens of other applications (Mailpit),
 * `fullPage: false` for what was scrolled into view inside a dialog.
 *
 * While recording a video the screen only holds still for a moment: a full-page capture
 * and the audit would make it jump.
 */
export async function shot(page: Page, name: string, { audit = true, fullPage = true } = {}): Promise<void> {
    if (RECORDING) return page.waitForTimeout(1_500);
    await page.screenshot({ path: `${process.env.SHOTS_DIR ?? 'screenshots'}/${name}.png`, fullPage });
    if (audit) await auditAccessibility(page, name);
}

/** Name of the flow's video, in Portuguese (validate.mjs: videos/01-login-recusado.webm). */
export function video(name: string): { annotation: { type: string; description: string } } {
    return { annotation: { type: 'video', description: name } };
}

/** A phone next to the test's own page. Its video, when recording, joins the ones of the flow. */
export async function openPhone(browser: Browser, info: TestInfo): Promise<{ page: Page; close: () => Promise<void> }> {
    const context = await browser.newContext({
        viewport: PHONE,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        ...(RECORDING ? { recordVideo: { dir: info.outputPath('celular'), size: PHONE } } : {}),
    });
    const page = await context.newPage();

    return {
        page,
        close: async () => {
            const video = page.video();
            await context.close();
            if (video) await info.attach('video-celular', { path: await video.path(), contentType: 'video/webm' });
        },
    };
}

/** WCAG problems of the screens captured so far, in the order they were found. */
const accessibilityProblems: string[] = [];

/**
 * WCAG 2.1 A/AA violations that axe-core can detect: contrast, labels, landmarks, ARIA.
 * Only collected here: the flows depend on each other, so failing on the first screen
 * would hide the problems of all the next ones.
 */
async function auditAccessibility(page: Page, screen: string): Promise<void> {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    for (const { id, impact, nodes } of violations) {
        for (const node of nodes) {
            accessibilityProblems.push(
                `${screen}: ${id} (${impact}) ${node.target.join(' ')}: ${node.any[0]?.message ?? node.failureSummary}`,
            );
        }
    }
}

/** Called once, after the flows of a file (afterAll). */
export function expectAccessibleScreens(): void {
    expect(accessibilityProblems.splice(0), 'accessibility problems on the captured screens').toEqual([]);
}

/** The field is marked as invalid, has the focus and announces this message. */
export async function expectFocusedError(field: Locator, message: string | RegExp): Promise<void> {
    await expect(field).toBeFocused();
    await expect(field).toHaveAttribute('aria-invalid', 'true');
    await expect(field).toHaveAccessibleDescription(message);
}

/** The field is no longer marked, or announced, as having this error (a hint it has stays). */
export async function expectNoError(field: Locator, message: string | RegExp): Promise<void> {
    await expect(field).not.toHaveAttribute('aria-invalid', 'true');
    await expect(field).not.toHaveAccessibleDescription(message);
}

export async function signIn(page: Page, login = DEV_LOGIN.username, password = DEV_LOGIN.password): Promise<void> {
    await page.goto('/entrar');
    await page.getByLabel('Usuário ou e-mail').fill(login);
    await page.getByLabel('Senha').fill(password);
    await page.getByRole('button', { name: 'Entrar' }).click();
    await expect(page).toHaveURL(/\/painel$/);
}

/**
 * A valid CPF built from a numeric seed (the first 9 digits, zero-padded, plus both check
 * digits): each run registers its own customer, since a CPF is unique per workshop.
 */
export function cpfFrom(seed: number): string {
    const base = String(seed % 1_000_000_000).padStart(9, '0').split('').map(Number);
    if (base.every((digit) => digit === base[0])) base[8] = (base[8] + 1) % 10;
    const check = (digits: number[]): number => {
        const sum = digits.reduce((total, digit, index) => total + digit * (digits.length + 1 - index), 0);
        const rest = (sum * 10) % 11;
        return rest === 10 ? 0 : rest;
    };
    const first = check(base);
    const digits = [...base, first, check([...base, first])].join('');
    return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6, 9)}-${digits.slice(9)}`;
}

/** Today plus some days at the workshop (São Paulo): "31/12/2026" in pt-BR, "2026-12-31" in sv-SE. */
export function localDate(days: number, locale: 'pt-BR' | 'sv-SE'): string {
    return new Date(Date.now() + days * 86_400_000).toLocaleDateString(locale, { timeZone: 'America/Sao_Paulo' });
}

/** Picks the first option whose text contains `text`. */
export async function selectByText(select: Locator, text: string): Promise<void> {
    const option = select.locator('option', { hasText: text }).first();
    await expect(option).toBeAttached();
    const value = await option.getAttribute('value');
    await select.selectOption(value ?? '');
}

/** Fails when the page scrolls sideways (content wider than the viewport). */
export async function expectNoHorizontalScroll(page: Page): Promise<void> {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, 'page is wider than the viewport').toBeLessThanOrEqual(1);
}

/** Stock balance of a part as shown on /estoque (whole units: "12 un" → 12). */
export async function stockBalance(page: Page, sku: string): Promise<number> {
    await page.goto('/estoque');
    const balance = page.locator('tr', { hasText: sku }).first().locator('td').nth(1).locator('span').first();
    await expect(balance).toBeVisible();
    return Number.parseInt((await balance.innerText()).replace(/\./g, ''), 10);
}

/**
 * Makes sure the part has at least `minimum` units, receiving 10 through the stock screen
 * when it does not: the flows can run again on a local database that earlier runs used.
 */
export async function ensureStock(page: Page, sku: string, minimum: number): Promise<number> {
    const before = await stockBalance(page, sku);
    if (before >= minimum) return before;

    await page.locator('tr', { hasText: sku }).first().getByRole('button', { name: 'Entrada' }).click();
    const modal = page.getByRole('dialog');
    await modal.getByLabel(/Quantidade/).fill('10');
    await modal.getByRole('button', { name: 'Registrar' }).click();
    await expect(modal).toBeHidden();
    return stockBalance(page, sku);
}
