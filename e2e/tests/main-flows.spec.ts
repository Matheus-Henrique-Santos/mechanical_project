import { expect, test, type Locator } from '@playwright/test';
import { DEV_LOGIN, cpfFrom, ensureStock, expectAccessibleScreens, expectFocusedError, expectNoError, expectNoHorizontalScroll, localDate, openPhone, selectByText, shot, signIn, stockBalance, video } from './helpers';

/**
 * The main flows of Torque against the Docker stack, as the development user
 * (Matheus / 123, owner of the seeded demo workshop): customer, quote, the
 * customer's answer through the signed link, service order, stock, payment,
 * delivery, the API with a token made on screen, and every screen on a phone.
 */
test.describe.configure({ mode: 'serial' });

const SUFFIX = Date.now().toString().slice(-6);
const CUSTOMER = `Cliente E2E ${SUFFIX}`;
// A new valid CPF on each run: the CPF is unique per workshop and a PC keeps its database.
const CUSTOMER_CPF = cpfFrom(Number(`529${SUFFIX}`));
// The longest code and name a part may have, the name with a 60-character reference that has no
// space to break at: lists and tables wrap them instead of pushing the actions out of sight.
const LONG_SKU = `ZK${SUFFIX}-${'A1'.repeat(15)}Z`;
const LONG_PART = `Zeta kit de embreagem completo com rolamento ${SUFFIX} REF-${'X9'.repeat(30)}`;

test.afterAll(() => expectAccessibleScreens());

test.beforeEach(({ context }) => {
    // Livewire actions guarded with wire:confirm open a native dialog.
    context.on('dialog', (dialog) => dialog.accept());
});

test('the login page refuses a wrong password with a generic message', video('login-recusado'), async ({ page }) => {
    await page.goto('/entrar');
    await shot(page, '01-login');

    await page.getByLabel('Usuário ou e-mail').fill(DEV_LOGIN.username);
    await page.getByLabel('Senha').fill('errada');
    await page.getByRole('button', { name: 'Entrar' }).click();

    await expectFocusedError(page.getByLabel('Usuário ou e-mail'), 'Usuário, e-mail ou senha incorretos.');
    await expect(page).toHaveURL(/\/entrar$/);
    await shot(page, '02-login-error');
});

test('Matheus signs in by user name and lands on the demo workshop dashboard', video('login-e-painel'), async ({ page }) => {
    await signIn(page, 'matheus');

    await expect(page.getByText('Auto Center Demonstração').first()).toBeVisible();
    await expect(page.getByText('Recebido').first()).toBeVisible();
    await shot(page, '03-dashboard');
});

test('registers a customer, refusing an invalid CPF first', video('cadastro-de-cliente'), async ({ page }) => {
    await signIn(page);
    await page.goto('/clientes');
    await expect(page.getByText('Ana Souza')).toBeVisible();

    await page.getByRole('button', { name: 'Novo cliente' }).click();
    const form = page.getByRole('dialog');
    await form.getByLabel('Nome').fill(CUSTOMER);
    await form.getByLabel('CPF').fill('111.111.111-11');
    await form.getByLabel('Telefone').fill('(11) 98765-4321');
    await form.getByRole('button', { name: 'Salvar' }).click();
    await expectFocusedError(form.getByLabel('CPF'), /CPF/);
    await shot(page, '04-customer-invalid-cpf');

    // The message goes away once the field is corrected, before the form is sent again.
    await form.getByLabel('CPF').fill(CUSTOMER_CPF);
    await form.getByLabel('CPF').press('Tab');
    await expectNoError(form.getByLabel('CPF'), /CPF/);
    await form.getByRole('button', { name: 'Salvar' }).click();
    await expect(page.getByText(CUSTOMER).first()).toBeVisible();
    await shot(page, '05-customer-saved');
});

test('quote → customer approves by link → service order → stock → payment → delivery', video('do-orcamento-a-entrega'), async ({ page, browser }, info) => {
    await signIn(page);
    const filtersBefore = await ensureStock(page, 'FO-001', 2);

    // Draft quote for a demo customer and vehicle.
    await page.goto('/orcamentos');
    await page.getByRole('button', { name: 'Novo orçamento' }).click();
    const modal = page.getByRole('dialog');
    await modal.getByLabel('Cliente').fill('Ana');
    await modal.getByRole('button', { name: /Ana Souza/ }).click();
    await selectByText(modal.getByLabel('Veículo'), 'Gol');
    await modal.getByRole('button', { name: 'Criar rascunho' }).click();
    await expect(page).toHaveURL(/\/orcamentos\/\d+$/);

    // One service and one part from the catalog.
    await selectByText(page.locator('#catalog-id'), 'Troca de óleo e filtro');
    await page.getByRole('button', { name: 'Adicionar', exact: true }).click();
    await expect(page.getByRole('cell', { name: /Troca de óleo e filtro/ }).first()).toBeVisible();

    await page.getByRole('radiogroup', { name: 'Tipo de item' }).getByText('Peça').click();
    await selectByText(page.locator('#catalog-id'), 'FO-001');
    await page.locator('#item-quantity').fill('1');
    await page.getByRole('button', { name: 'Adicionar', exact: true }).click();
    await expect(page.getByRole('cell', { name: /Filtro de óleo/ }).first()).toBeVisible();
    await shot(page, '06-quote-draft');

    // The validity on screen is the one that goes out, even without its own "Alterar".
    const validity = page.getByLabel('Validade em dias, a partir do envio');
    await validity.fill('120');
    await page.getByRole('button', { name: 'Marcar como enviado' }).click();
    await expect(page.getByRole('alert')).toContainText('O orçamento não foi enviado');
    await expect(validity).toHaveAttribute('aria-invalid', 'true');
    await shot(page, '06b-quote-send-refused');
    await validity.fill('30');
    await page.getByRole('button', { name: 'Marcar como enviado' }).click();
    await expect(page.getByText(`Vale até ${localDate(30, 'pt-BR')}`)).toBeVisible();
    const link = page.locator('#approval-url');
    await expect(link).toBeVisible();
    const approvalUrl = await link.inputValue();
    expect(approvalUrl).toContain('signature=');
    await shot(page, '07-quote-sent');

    // The customer answers from a fresh browser, without signing in.
    const { page: publicPage, close: closePublicPage } = await openPhone(browser, info);
    const approvalPath = new URL(approvalUrl).pathname + new URL(approvalUrl).search;
    // The page tells the shop it was opened with a request of its own: wait for its answer,
    // or the shop may look before it landed.
    const viewed = publicPage.waitForResponse((response) => response.url().includes('/visto') && response.request().method() === 'POST');
    await publicPage.goto(approvalPath);
    expect((await viewed).status()).toBe(204);
    await shot(publicPage, '08-approval-page-phone');
    await expectNoHorizontalScroll(publicPage);

    // The shop sees the customer opened it, takes it back to fix something and sends it again.
    await page.reload();
    await expect(page.getByText(/O cliente abriu o link em/)).toBeVisible();
    // On a phone the button is far below the notice: the notice comes into view by itself.
    const desktop = page.viewportSize();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole('button', { name: 'Retirar para revisão' }).click();
    const warning = page.getByText(/Avise o cliente: ele já tinha aberto o orçamento/);
    await expect(warning).toBeInViewport();
    await shot(page, '07b-quote-withdrawn-phone');
    if (desktop) await page.setViewportSize(desktop);
    await expect(warning).toBeVisible();
    await shot(page, '07b-quote-withdrawn');
    await publicPage.reload();
    await expect(publicPage.getByText('A oficina está revisando este orçamento')).toBeVisible();
    await expect(publicPage.getByRole('button', { name: 'Enviar resposta' })).toHaveCount(0);
    await shot(publicPage, '08b-approval-under-review-phone');
    await page.getByRole('button', { name: 'Marcar como enviado' }).click();
    await expect(page.locator('#approval-url')).toBeVisible();
    await publicPage.reload();

    await publicPage.getByRole('button', { name: 'Enviar resposta' }).click();
    await expect(publicPage.getByText('Resposta recebida. A oficina já foi avisada.')).toBeVisible();
    await shot(publicPage, '09-approval-answered-phone');

    // A tampered link is refused (a signature starting with 0 gets a 1, or the link would not change).
    const tampered = await publicPage.goto(approvalPath.replace(/signature=(.)/, (_, first: string) => `signature=${first === '0' ? '1' : '0'}`));
    expect(tampered?.status()).toBe(403);
    await closePublicPage();

    // Back at the shop: open the service order from the approved quote.
    await page.reload();
    await expect(page.getByText('Resposta do cliente')).toBeVisible();
    await page.getByRole('button', { name: 'Abrir ordem de serviço' }).click();
    await expect(page).toHaveURL(/\/ordens\/\d+$/);
    const orderUrl = page.url();

    await page.getByRole('button', { name: 'Iniciar serviço' }).click();
    await expect(page.getByRole('button', { name: 'Marcar como pronta' })).toBeVisible();
    await shot(page, '10-order-in-progress');

    // Starting the job took the filter off the shelf (12 → 11 on a fresh database).
    expect(await stockBalance(page, 'FO-001')).toBe(filtersBefore - 1);
    await shot(page, '11-stock');

    await page.goto(orderUrl);
    await page.getByRole('button', { name: 'Marcar como pronta' }).click();
    // With a balance due, only the owner's override is offered.
    await expect(page.getByRole('button', { name: 'Entregar com saldo' })).toBeVisible();

    // Receive the whole balance by Pix; then the plain delivery appears.
    await page.getByRole('button', { name: 'Receber' }).click();
    const pay = page.getByRole('dialog');
    await pay.getByText('Pix', { exact: true }).click();
    await shot(page, '12-payment-modal');
    await pay.getByRole('button', { name: 'Confirmar recebimento' }).click();
    await expect(pay).toBeHidden();

    await page.getByRole('button', { name: 'Entregar ao cliente' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Entregue.' })).toBeVisible();
    await shot(page, '13-order-delivered');

    await page.goto('/caixa');
    await expect(page.getByText('Pix').first()).toBeVisible();
    await shot(page, '14-cash-of-the-day');
});

test('walk-in order: lines change what is owed, and a car that left owing stays within reach', video('os-avulsa-com-saldo'), async ({ page }) => {
    await signIn(page);
    await page.goto('/ordens');
    await page.getByRole('button', { name: 'Nova OS avulsa' }).click();
    const modal = page.getByRole('dialog');
    await modal.getByRole('searchbox', { name: 'Cliente' }).fill('Ana');
    await modal.getByRole('button', { name: /Ana Souza/ }).click();
    await selectByText(modal.getByLabel('Veículo'), 'Gol');
    // Never lower than the reading of an earlier run on the same database.
    await modal.getByLabel(/Quilometragem na entrada/).fill(String(85_000 + Math.floor((Date.now() - Date.UTC(2026, 11, 1)) / 60_000)));
    await shot(page, '15-walk-in-check-in');
    await modal.getByRole('button', { name: 'Abrir OS' }).click();
    await expect(page).toHaveURL(/\/ordens\/\d+$/);
    const orderPath = new URL(page.url()).pathname;
    const orderNumber = /\d{6}/.exec(await page.getByRole('heading', { level: 1 }).innerText())?.[0] ?? '';

    // The payments card follows the lines without reloading the page.
    const payments = page.getByRole('region', { name: 'Recebimentos' });
    await expect(payments.getByText('Quitada')).toBeVisible();
    await selectByText(page.locator('#item-catalog'), 'Troca de óleo e filtro');
    await page.getByRole('button', { name: 'Adicionar', exact: true }).click();
    await expect(payments.getByRole('button', { name: 'Receber' })).toBeVisible();
    await expect(payments.getByText('A receber')).toBeVisible();

    await page.getByRole('button', { name: 'Iniciar serviço' }).click();
    await page.getByRole('button', { name: 'Marcar como pronta' }).click();
    await expect(page.getByRole('button', { name: 'Entregar com saldo' })).toBeVisible();

    // On a phone the refusal of the yard comes into view, far above the card that was touched.
    const desktop = page.viewportSize();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/ordens');
    const card = page.getByRole('listitem').filter({ has: page.locator(`a[href$="${orderPath}"]`) });
    await card.getByRole('button', { name: 'Entregar ao cliente' }).click();
    await expect(page.getByRole('alert')).toContainText('a receber');
    await expect(page.getByRole('alert')).toBeInViewport();
    await shot(page, '15b-phone-delivery-refused');
    if (desktop) await page.setViewportSize(desktop);

    await page.goto(orderPath);
    await page.getByRole('button', { name: 'Entregar com saldo' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Entregue.' })).toBeVisible();
    await shot(page, '16-walk-in-delivered-owing');

    // Searching reaches the orders that already left, and a phone number is no error page.
    await page.goto('/ordens');
    const search = page.getByLabel('Buscar ordem de serviço');
    const owing = page.getByRole('region', { name: 'Entregues com saldo a receber' });
    await search.fill('21900000000');
    await expect(owing).toBeHidden();
    await search.fill(orderNumber);
    await expect(owing.locator(`a[href$="${orderPath}"]`)).toContainText('A receber');
    await shot(page, '17-orders-search');
});

test('a car sold to another customer changes owner by its plate', video('transferencia-de-veiculo'), async ({ page }) => {
    await signIn(page);
    // A plate per run (ABC1D23 spelling), since a PC keeps its database.
    const [a, b, c, d, e, f] = [...SUFFIX].map(Number);
    const letter = (digit: number): string => String.fromCharCode(65 + digit);
    const plate = `V${letter(a)}${letter(b)}${c}${letter(d)}${e}${f}`;

    await page.goto('/clientes');
    await page.getByLabel('Buscar cliente').fill(CUSTOMER);
    await page.getByRole('link', { name: CUSTOMER }).click();
    await page.getByRole('button', { name: 'Novo veículo' }).click();
    const form = page.getByRole('dialog');
    await form.getByLabel('Placa').fill(plate);
    await form.getByLabel('Marca').fill('Renault');
    await form.getByLabel('Modelo', { exact: true }).fill('Sandero');
    await form.getByLabel('Quilometragem atual').fill('42000');
    await form.getByRole('button', { name: 'Salvar' }).click();
    await expect(page.locator(`[data-plate="${plate}"]`)).toBeVisible();

    // An order of the previous owner is still open.
    await page.goto('/ordens');
    await page.getByRole('button', { name: 'Nova OS avulsa' }).click();
    await form.getByRole('searchbox', { name: 'Cliente' }).fill(CUSTOMER);
    await form.getByRole('button', { name: new RegExp(CUSTOMER) }).click();
    await form.getByRole('button', { name: 'Abrir OS' }).click();
    await expect(page).toHaveURL(/\/ordens\/\d+$/);
    const openOrder = page.url();

    // The buyer, new at the shop, brings the same car.
    await page.goto('/clientes');
    await page.getByRole('button', { name: 'Novo cliente' }).click();
    await form.getByLabel('Nome').fill(`Comprador E2E ${SUFFIX}`);
    await form.getByRole('button', { name: 'Salvar' }).click();
    await expect(page.getByText('Nenhum veículo cadastrado')).toBeVisible();
    const buyerPage = page.url();
    const offer = form.getByRole('region', { name: 'O carro mudou de dono?' });
    const typePlate = async (): Promise<void> => {
        await page.goto(buyerPage);
        await page.getByRole('button', { name: 'Novo veículo' }).click();
        await form.getByLabel('Placa').fill(plate);
        await form.getByRole('button', { name: 'Salvar' }).click();
        await expect(offer).toContainText(CUSTOMER);
    };
    await typePlate();
    await expectFocusedError(form.getByLabel('Placa'), /Se o carro mudou de dono, transfira abaixo\./);
    await shot(page, '18-vehicle-transfer-offer');
    await offer.getByRole('button', { name: /^Transferir para Comprador/ }).click();
    await expect(offer.getByRole('alert')).toContainText('Entregue ou cancele a ordem antes de transferir.');
    const desktop = page.viewportSize();
    await page.setViewportSize({ width: 390, height: 844 });
    await offer.getByRole('alert').scrollIntoViewIfNeeded();
    await expect(offer.getByRole('alert')).toBeInViewport();
    await expectNoHorizontalScroll(page);
    await shot(page, '18b-phone-vehicle-transfer-refused', { fullPage: false });
    if (desktop) await page.setViewportSize(desktop);

    await page.goto(openOrder);
    await page.getByRole('button', { name: 'Cancelar ordem' }).click();
    await form.getByLabel('Motivo').fill('Carro vendido antes do serviço');
    await form.getByRole('button', { name: 'Cancelar ordem' }).click();
    await expect(page.getByText('Ordem cancelada em')).toBeVisible();
    await typePlate();

    await offer.getByRole('button', { name: /^Transferir para Comprador/ }).click();
    await expect(form).toBeHidden();
    await expect(page.locator(`[data-plate="${plate}"]`)).toBeVisible();
    await expect(page.getByText('42.000 km')).toBeVisible();
    await shot(page, '19-vehicle-transferred');
});

test('issues an API token on screen and the API honours its permissions', video('token-da-api'), async ({ page, request }) => {
    await signIn(page);
    await page.goto('/equipe/tokens');
    await page.getByLabel('Nome da integração').fill(`e2e ${SUFFIX}`);
    await page.getByLabel(/Ler clientes/).check();
    await page.getByRole('button', { name: 'Criar token' }).click();

    const secret = (await page.locator('[data-token]').innerText()).trim();
    expect(secret).toMatch(/^\d+\|tq_/);
    await shot(page, '15-token-created');

    const headers = { Accept: 'application/json', Authorization: `Bearer ${secret}` };

    expect((await request.get('/api/v1/customers', { headers: { Accept: 'application/json' } })).status()).toBe(401);

    const customers = await request.get('/api/v1/customers', { headers });
    expect(customers.status()).toBe(200);
    expect(((await customers.json()) as { data: unknown[] }).data.length).toBeGreaterThanOrEqual(4);

    expect((await request.get('/api/v1/service-orders', { headers })).status()).toBe(403);
});

const SCREENS = [
    '/painel', '/clientes', '/orcamentos', '/ordens', '/agenda', '/estoque', '/catalogo/servicos',
    '/catalogo/pecas', '/caixa', '/lembretes', '/auditoria', '/equipe', '/equipe/tokens',
];

test('every screen opens on desktop', video('todas-as-telas'), async ({ page }) => {
    await signIn(page);

    await page.goto('/catalogo/pecas');
    await page.getByRole('button', { name: 'Nova peça' }).first().click();
    const partForm = page.getByRole('dialog');
    await partForm.getByLabel('Código (SKU)').fill(LONG_SKU);
    await partForm.getByLabel('Nome').fill(LONG_PART);
    await partForm.getByLabel('Custo').fill('100,00');
    await partForm.getByLabel('Preço de venda').fill('150,00');
    await partForm.getByRole('button', { name: 'Salvar' }).click();
    await expect(partForm).toBeHidden();

    for (const [index, path] of SCREENS.entries()) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(200);
        await shot(page, `20-desktop-${String(index).padStart(2, '0')}${path.replaceAll('/', '-')}`);
    }

    // Desktops keep the tables; the phone cards stay out of sight (and out of the accessibility tree).
    for (const [path, list] of [['/catalogo/servicos', 'Serviços'], ['/catalogo/pecas', 'Peças'], ['/estoque', 'Saldos das peças']]) {
        await page.goto(path);
        await expect(page.locator('table')).toBeVisible();
        await expect(page.getByRole('list', { name: list })).toBeHidden();
    }

    // Stock in between: a tablet (no sidebar) and a 1024px laptop (sidebar takes 16rem) get the cards, since the
    // whole table does not fit their content area; from 1280px the table fits without scrolling inside its card.
    const wide = page.viewportSize();
    for (const width of [700, 1024]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/estoque');
        await expect(page.locator('[data-stock-table]')).toBeHidden();
        await expectCardsFit(page.getByRole('list', { name: 'Saldos das peças' }));
        await expectNoHorizontalScroll(page);
        await expect(page.getByRole('button', { name: 'Histórico de FO-001' })).toBeVisible();
        await shot(page, `31e-stock-${width}px`);
    }
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/estoque');
    const table = page.locator('[data-stock-table]');
    await expect(table).toBeVisible();
    expect(await table.evaluate((el) => el.scrollWidth - el.clientWidth), 'stock table scrolls inside its card at 1280px').toBeLessThanOrEqual(1);
    await expectNoHorizontalScroll(page);
    await shot(page, '31f-stock-1280px');

    // The longest code and name wrap in the tables (and in the stock cards in between): nothing scrolls inside
    // its card and the row's actions stay in view.
    for (const width of [800, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto(`/catalogo/pecas?busca=${LONG_SKU}`);
        const catalog = page.locator('table').locator('xpath=..');
        expect(await catalog.evaluate((el) => el.scrollWidth - el.clientWidth), `part table scrolls inside its card at ${width}px`).toBeLessThanOrEqual(1);
        await expectNoHorizontalScroll(page);
        await expect(page.locator('tr', { hasText: LONG_SKU }).getByRole('button', { name: /^Desativar/ })).toBeInViewport({ ratio: 1 });
        if (width === 1280) await shot(page, '31g-long-part-catalog');

        await page.goto(`/estoque?busca=${LONG_SKU}`);
        if (width === 1280) {
            const stock = page.locator('[data-stock-table]');
            await expect(stock).toBeVisible();
            expect(await stock.evaluate((el) => el.scrollWidth - el.clientWidth), 'stock table scrolls inside its card').toBeLessThanOrEqual(1);
        } else {
            await expectCardsFit(page.getByRole('list', { name: 'Saldos das peças' }));
        }
        await expectNoHorizontalScroll(page);
        await expect(page.getByRole('button', { name: `Histórico de ${LONG_SKU}` })).toBeInViewport({ ratio: 1 });
    }
    if (wide) await page.setViewportSize(wide);

    // A 419 (session gone, or the page older than a deploy): Portuguese, not Livewire's English dialog.
    // Laravel 13 lets a same-origin request without a session through, so the answer is simulated.
    await page.goto('/catalogo/servicos');
    let dialogs = 0;
    page.on('dialog', (dialog) => {
        dialogs += 1;
        void dialog.dismiss();
    });
    await page.route(/\/livewire[^/]*\/update/, (route) => route.fulfill({ status: 419, body: '' }));
    await page.getByRole('button', { name: 'Novo serviço' }).first().click();
    const expired = page.getByRole('alert').filter({ hasText: 'Esta página expirou.' });
    await expect(expired).toBeVisible();
    await expect(expired.getByRole('button', { name: 'Recarregar' })).toBeFocused();
    expect(dialogs, 'Livewire showed its own dialog for the 419').toBe(0);
    await shot(page, '20-desktop-page-expired');
    await page.unroute(/\/livewire[^/]*\/update/);
    await expired.getByRole('button', { name: 'Recarregar' }).click();
    await expect(expired).toBeHidden();
});

test('every screen fits a phone without sideways scrolling', video('todas-as-telas-no-celular'), async ({ browser }, info) => {
    const { page, close } = await openPhone(browser, info);
    await signIn(page);

    for (const [index, path] of SCREENS.entries()) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(200);
        await shot(page, `30-phone-${String(index).padStart(2, '0')}${path.replaceAll('/', '-')}`);
        await expectNoHorizontalScroll(page);
    }

    // Lists stay usable: the quote shows its customer in full, the catalog's row actions are reachable.
    await page.goto('/orcamentos');
    const customerName = page.locator('[data-quote-customer] p').first();
    await expect(customerName).toHaveText('Ana Souza');
    expect(await customerName.evaluate((el) => el.scrollWidth <= el.clientWidth), 'customer name is cut').toBe(true);

    // The customer's latest orders keep the car and its plate in full on narrow phones.
    await page.goto('/clientes');
    await page.getByRole('link', { name: /Ana Souza/ }).first().click();
    const orderVehicle = page.locator('[data-order-vehicle]').first();
    for (const width of [390, 412]) {
        await page.setViewportSize({ width, height: 844 });
        await expect(orderVehicle).toContainText('ABC1D23');
        expect(await orderVehicle.evaluate((el) => el.scrollWidth <= el.clientWidth), `plate is cut at ${width}px`).toBe(true);
    }
    await shot(page, '31-phone-customer-orders');
    await page.setViewportSize({ width: 390, height: 844 });

    // The agenda shows one day at a time, and the tab strip keeps the current page's tab in view.
    await page.goto('/agenda');
    await expect(page.getByRole('group', { name: 'Dia' })).toBeVisible();
    await expect(page.locator('table')).toBeHidden();
    await expect(page.locator('[role="group"][aria-label="Dia"] [aria-pressed="true"]')).toBeInViewport();
    // A new booking never starts from a day that is over.
    await page.getByRole('button', { name: 'Nova reserva' }).click();
    const booking = page.getByRole('dialog');
    expect((await booking.getByLabel('Data').inputValue()) >= localDate(0, 'sv-SE')).toBe(true);
    await shot(page, '32-phone-new-booking');
    // A slot that ends before it starts is told under the start; fixing the end takes the message away.
    await booking.getByLabel('Box').selectOption({ index: 1 });
    await booking.getByLabel('Início').fill('10:00');
    await booking.getByLabel('Fim').fill('09:00');
    await booking.getByRole('button', { name: 'Reservar' }).click();
    await expect(booking.getByLabel('Início')).toHaveAttribute('aria-invalid', 'true');
    await shot(page, '32b-phone-booking-refused');
    await booking.getByLabel('Fim').fill('11:00');
    await booking.getByLabel('Fim').press('Tab');
    await expect(booking.getByLabel('Início')).not.toHaveAttribute('aria-invalid', 'true');
    await expect(booking.locator('.field-error:not([data-corrected])')).toHaveCount(0);
    await booking.locator('form').getByRole('button', { name: 'Fechar' }).click();
    await page.goto('/equipe');
    await expect(page.locator('#mobile-nav [aria-current="page"]')).toBeInViewport();

    // Catalog and stock are lists of cards on a phone: nothing inside them scrolls sideways, and
    // every action says which item it is for.
    await page.goto('/catalogo/servicos');
    await expect(page.locator('table')).toBeHidden();
    await expectCardsFit(page.getByRole('list', { name: 'Serviços' }));
    const deactivate = page.getByRole('button', { name: 'Desativar Troca de óleo e filtro' });
    await deactivate.scrollIntoViewIfNeeded();
    await expect(deactivate).toBeInViewport();
    await shot(page, '31-phone-catalog-actions');

    await page.goto('/catalogo/pecas');
    await expect(page.locator('table')).toBeHidden();
    await expectCardsFit(page.getByRole('list', { name: 'Peças' }));
    await expect(page.getByRole('list', { name: 'Peças' }).getByRole('listitem').filter({ hasText: 'FO-001' })).toContainText('Margem');
    await shot(page, '31b-phone-part-catalog');

    await page.goto('/estoque');
    await expect(page.locator('table')).toBeHidden();
    await expectCardsFit(page.getByRole('list', { name: 'Saldos das peças' }));
    const history = page.getByRole('button', { name: 'Histórico de FO-001' });
    await history.scrollIntoViewIfNeeded();
    await expect(history).toBeInViewport();
    await expect(page.locator('[data-stock-card="FO-001"] [data-stock-balance]')).toHaveText(/\d+ un/);
    await history.click();
    await expect(page.getByRole('dialog')).toContainText('Histórico de FO-001');
    await shot(page, '31c-phone-stock-history', { fullPage: false });
    await page.getByRole('dialog').getByRole('button', { name: 'Fechar' }).first().click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await shot(page, '31d-phone-stock');

    // The longest code and name wrap inside their cards, and the buttons stay on screen.
    await page.goto(`/catalogo/pecas?busca=${LONG_SKU}`);
    await expectCardsFit(page.getByRole('list', { name: 'Peças' }));
    const longCard = page.locator('[data-catalog-card]', { hasText: LONG_SKU });
    await expect(longCard.getByRole('button', { name: /^Editar/ })).toBeInViewport({ ratio: 1 });
    await expect(longCard.getByRole('button', { name: /^Desativar/ })).toBeInViewport({ ratio: 1 });
    await expectNoHorizontalScroll(page);
    await shot(page, '31h-phone-long-part');
    await page.goto(`/estoque?busca=${LONG_SKU}`);
    await expectCardsFit(page.getByRole('list', { name: 'Saldos das peças' }));
    const longHistory = page.getByRole('button', { name: `Histórico de ${LONG_SKU}` });
    await longHistory.scrollIntoViewIfNeeded();
    await expect(longHistory).toBeInViewport({ ratio: 1 });
    await expectNoHorizontalScroll(page);

    await close();
});

/** Each card of the list fits its width: nothing hidden to the right of a name, code or button. */
async function expectCardsFit(list: Locator): Promise<void> {
    await expect(list).toBeVisible();
    const cards = list.getByRole('listitem');
    expect(await cards.count()).toBeGreaterThan(0);
    const cut = await cards.evaluateAll((items) => items.filter((item) => item.scrollWidth > item.clientWidth).map((item) => item.textContent?.trim().slice(0, 40)));
    expect(cut, 'cards wider than the phone').toEqual([]);
}
