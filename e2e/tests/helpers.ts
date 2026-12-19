import AxeBuilder from '@axe-core/playwright';
import { expect, type Locator, type Page } from '@playwright/test';

export const DEV_LOGIN = { username: 'Matheus', password: '123' };

/**
 * Full-page screenshot: a CI artifact (e2e/screenshots) or, with `dev.sh validate`,
 * part of the local report (SHOTS_DIR = validacao/<data>/screenshots).
 *
 * Every screen captured is also checked for accessibility, in the state it is in (errors
 * on display included).
 */
export async function shot(page: Page, name: string): Promise<void> {
    await page.screenshot({ path: `${process.env.SHOTS_DIR ?? 'screenshots'}/${name}.png`, fullPage: true });
    await expectAccessible(page, name);
}

/**
 * No WCAG 2.1 A/AA violation that axe-core can detect: contrast, labels, landmarks, ARIA.
 * Soft, so that one run reports the problems of every screen instead of only the first.
 */
export async function expectAccessible(page: Page, screen: string): Promise<void> {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    const problems = violations.flatMap(({ id, impact, nodes }) =>
        nodes.map((node) => `${id} (${impact}) ${node.target.join(' ')}: ${node.any[0]?.message ?? node.failureSummary}`),
    );
    expect.soft(problems, `accessibility of ${screen}`).toEqual([]);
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
