import { execFileSync } from 'node:child_process';
import { expect, test, type APIRequestContext, type Page } from '@playwright/test';
import { expectAccessibleScreens, selectByText, shot, signIn, video } from './helpers';

/**
 * Torque plugged into the real shared services (CI job "Ecosystem", compose.eco.yaml):
 * the bay agenda lives in agenda-api, the revision reminders go out through
 * notifica-api and the quote PDF is rendered by doc-forge. Runs after
 * main-flows.spec.ts, whose delivered order left the revision reminder used here.
 * Skipped unless ECO=1, so the plain e2e job keeps its own stack.
 */
test.skip(process.env.ECO !== '1', 'needs the shared services (ECO=1, compose.eco.yaml)');
test.describe.configure({ mode: 'serial' });

const AGENDA = process.env.AGENDA_URL ?? 'http://127.0.0.1:8110';
const AGENDA_KEY = process.env.AGENDA_KEY ?? 'ag_dev_matheus_123';
const NOTIFICA_MAILPIT = process.env.NOTIFICA_MAILPIT_URL ?? 'http://127.0.0.1:8095';
const COMPOSE = ['compose', '-f', '../compose.yaml', '-f', '../compose.eco.yaml'];

/** Monday of the week after next: a working day, in the future and clear of demo data. */
function targetMonday(): string {
    const day = new Date();
    day.setHours(12, 0, 0, 0);
    day.setDate(day.getDate() + ((8 - day.getDay()) % 7 || 7) + 7);
    return day.toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' });
}

type AgendaBooking = { id: string; resource_id: string; starts_at: string; ends_at: string; status: string; external_ref: string | null };

async function agendaBookings(request: APIRequestContext, date: string): Promise<AgendaBooking[]> {
    const response = await request.get(`${AGENDA}/v1/bookings`, {
        headers: { Authorization: `Bearer ${AGENDA_KEY}` },
        params: { from: `${date}T00:00:00-03:00`, to: `${date}T23:59:00-03:00`, status: 'confirmed' },
    });
    expect(response.status()).toBe(200);
    const body = (await response.json()) as { data: AgendaBooking[] };
    return body.data.filter((booking) => booking.external_ref?.startsWith('torque:workshop:'));
}

async function bookOnScreen(page: Page, date: string, start: string, end: string, notes: string): Promise<void> {
    await page.getByRole('button', { name: 'Nova reserva' }).click();
    const modal = page.getByRole('dialog');
    await selectByText(modal.getByLabel('Box'), 'Box 1');
    await modal.getByLabel('Data').fill(date);
    await modal.getByLabel('Início').fill(start);
    await modal.getByLabel('Fim').fill(end);
    await modal.getByLabel(/Observação/).fill(notes);
    await modal.getByRole('button', { name: 'Reservar' }).click();
}

test.afterAll(() => expectAccessibleScreens());

test.beforeEach(({ page }) => {
    page.on('dialog', (dialog) => dialog.accept());
});

test('a bay booking lives in agenda-api, a slot taken there is refused here, and a cancellation there frees it here', video('reserva-na-agenda-api'), async ({ page, request }) => {
    const date = targetMonday();
    await signIn(page);
    await page.goto(`/agenda?semana=${date}`);

    // Booked on screen → confirmed in agenda-api, against the resource Torque created for the bay.
    await bookOnScreen(page, date, '09:00', '10:00', 'Ecossistema: reserva');
    await expect(page.getByRole('dialog')).toBeHidden();
    // The week grid (the phone view keeps a hidden copy of each day).
    const week = page.locator('table');
    await expect(week.getByText('09:00–10:00')).toBeVisible();
    await shot(page, '20-eco-booking-confirmed');

    const [remote] = await agendaBookings(request, date);
    expect(remote, 'the booking must exist in agenda-api').toBeDefined();
    expect(new Date(remote.starts_at).toISOString()).toBe(new Date(`${date}T09:00:00-03:00`).toISOString());
    expect(new Date(remote.ends_at).toISOString()).toBe(new Date(`${date}T10:00:00-03:00`).toISOString());

    // Another system books 11:00–12:00 straight in agenda-api: Torque does not know it,
    // yet the agenda is the source of truth and the overlapping booking is refused.
    const taken = await request.post(`${AGENDA}/v1/bookings`, {
        headers: { Authorization: `Bearer ${AGENDA_KEY}`, 'Idempotency-Key': `eco-e2e-${Date.now()}` },
        data: { resource_id: remote.resource_id, starts_at: `${date}T11:00:00-03:00`, ends_at: `${date}T12:00:00-03:00`, external_ref: 'outro-sistema:e2e' },
    });
    expect(taken.status()).toBe(201);

    await bookOnScreen(page, date, '11:00', '11:30', 'Ecossistema: conflito');
    await expect(page.getByRole('dialog').getByText('Este box já está reservado nesse horário.')).toBeVisible();
    await shot(page, '21-eco-slot-taken-in-agenda');
    await page.getByRole('dialog').getByText('Fechar', { exact: true }).click();

    // Cancelled in agenda-api → signed webhook → the mirror disappears from Torque's agenda.
    const cancel = await request.post(`${AGENDA}/v1/bookings/${remote.id}/cancel`, {
        headers: { Authorization: `Bearer ${AGENDA_KEY}` },
    });
    expect(cancel.status()).toBe(200);
    await expect(async () => {
        await page.reload();
        await expect(week.getByText('09:00–10:00')).toHaveCount(0);
    }).toPass({ timeout: 45_000, intervals: [1_000, 2_000, 3_000] });
    await shot(page, '22-eco-cancelled-by-webhook');
    expect(await agendaBookings(request, date)).toHaveLength(0);
});

test('the quote PDF comes from doc-forge (no dompdf fallback)', video('pdf-pelo-doc-forge'), async ({ page }) => {
    await signIn(page);
    await page.goto('/orcamentos');
    const quote = await page.locator('a[href*="/orcamentos/"]').evaluateAll((links) =>
        links.map((link) => new URL((link as HTMLAnchorElement).href).pathname).find((path) => /^\/orcamentos\/\d+$/.test(path)));
    expect(quote, 'the demo workshop has a quote').toBeDefined();

    const response = await page.request.get(`${quote}/pdf`);
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('application/pdf');
    const pdf = await response.body();
    expect(pdf.subarray(0, 5).toString('latin1')).toBe('%PDF-');
    // dompdf stamps itself as the producer; the browser engine of doc-forge does not.
    expect(pdf.toString('latin1')).not.toMatch(/dompdf/i);
});

test('a due revision reminder reaches the customer through notifica-api', video('lembrete-pelo-notifica-api'), async ({ page, request }) => {
    // The order delivered in main-flows scheduled a revision in 6 months: run the daily job 7 months ahead.
    const ahead = new Date();
    ahead.setMonth(ahead.getMonth() + 7);
    const output = execFileSync('docker', [
        ...COMPOSE, 'exec', '-T', '--user', 'www-data', 'app',
        'php', 'artisan', 'reminders:send', `--date=${ahead.toLocaleDateString('sv-SE')}`,
    ], { encoding: 'utf8' });
    expect(output).toMatch(/[1-9]\d* aviso\(s\) enfileirado\(s\)/);

    // The e-mail lands in notifica-api's Mailpit, not in Torque's own.
    type Mail = { ID: string; Subject: string; To: { Address: string }[] };
    let mail: Mail | undefined;
    await expect(async () => {
        const inbox = await request.get(`${NOTIFICA_MAILPIT}/api/v1/messages`);
        mail = ((await inbox.json()) as { messages: Mail[] }).messages
            .find((message) => message.To.some((to) => to.Address === 'ana.souza@example.com'));
        expect(mail).toBeDefined();
    }).toPass({ timeout: 60_000, intervals: [1_000, 2_000, 3_000] });
    expect(mail!.Subject).toContain('Gol');

    await page.goto(`${NOTIFICA_MAILPIT}/view/${mail!.ID}`);
    await expect(page.getByText(mail!.Subject).first()).toBeVisible();
    await shot(page, '23-eco-reminder-via-notifica', { audit: false });
});
