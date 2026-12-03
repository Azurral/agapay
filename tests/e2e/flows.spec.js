import { test, expect } from '@playwright/test';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const PASSWORD = process.env.AGAPAY_SEED_PASSWORD ?? 'Agapay@2026';
const TODAY = new Date().toISOString().slice(0, 10);
const scratch = mkdtempSync(join(tmpdir(), 'agapay-e2e-'));

async function login(page, username) {
    // A background request still running (e.g. saving the menu's open/closed state) could set the old session cookie
    // again after it is cleared, so wait for it first.
    await page.waitForLoadState('networkidle');
    await page.context().clearCookies();   // a signed-in user would be sent past /login
    await page.goto('/login');
    await page.fill('#username', username);
    await page.fill('#password', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL('**/dashboard');
}

/** Types into a farmer search box and picks the matching result. */
async function pickFarmer(page, name) {
    await page.getByPlaceholder(/Search by name|^Name$/).fill(name);
    await page.getByRole('button', { name: new RegExp(name) }).first().click();
}

test('guests see the landing page, then each role lands on its own dashboard with a hamburger menu', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('link', { name: 'Log in to Agapay' })).toBeVisible();

    await page.goto('/login');
    await page.fill('#password', 'secret');
    await page.getByRole('button', { name: 'Show password' }).click();
    await expect(page.locator('#password')).toHaveAttribute('type', 'text');

    for (const [user, greeting, item] of [
        ['Admin_01', 'Hello, Admin', 'User Management'],
        ['Agritech_02', 'Hello, Agritech', 'Crisis Reports'],
        ['Encoder_03', 'Hello, Encoder', 'Beneficiary Profiles'],
    ]) {
        await login(page, user);
        await expect(page.getByText(greeting)).toBeVisible();
        // Earlier tests may have left this user's panel open, and that is remembered: start from closed.
        if (await page.locator('#side-panel').isVisible()) {
            await page.getByRole('button', { name: 'Close menu' }).click();
        }
        await expect(page.locator('#side-panel')).toBeHidden();
        await page.getByRole('button', { name: 'Open menu' }).click();
        await expect(page.locator('#side-panel').getByText(item, { exact: true })).toBeVisible();
        // The logo button closes it again (the open/closed state is remembered per user).
        await page.getByRole('button', { name: 'Close menu' }).click();
        await expect(page.locator('#side-panel')).toBeHidden();
    }
});

test('an encoder adds a farmer without an RSBSA number (N/A), who joins the LGU list only once a request is approved', async ({ page }) => {
    await login(page, 'Encoder_03');
    await page.goto('/beneficiaries/create');
    await page.fill('[name=first_name]', 'Lito');
    await page.fill('[name=last_name]', 'Bayang');
    await page.fill('[name=birthdate]', '1979-04-12');
    await page.fill('[name=house_no]', '8');
    await page.fill('[name=sitio]', 'Purok 4');
    await page.selectOption('[name=barangay_id]', { label: 'Samoki' });
    await page.fill('[name=farm_area_ha]', '1.25');
    await page.check('[name=consent]');
    await page.fill('[name=farm_latitude]', '17.0835');
    await page.fill('[name=farm_longitude]', '120.9830');
    await page.selectOption('[name=valid_id_type]', 'philsys');
    await page.fill('[name=valid_id_number]', '1234-5678-9012-3456');
    const id = join(scratch, 'valid-id.png');
    writeFileSync(id, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'));
    await page.setInputFiles('input[name=valid_id_photo]', id);
    const form = join(scratch, 'rsbsa-form.png');
    writeFileSync(form, Buffer.concat([readFileSync(id), Buffer.from('rsbsa-enrollment-form')]));
    await page.setInputFiles('input[name=rsbsa_form_scan]', form);
    await page.getByRole('button', { name: /Add Beneficiary/ }).last().click();

    await expect(page.getByText("Lito Bayang was added and is waiting for the Administrator's approval.")).toBeVisible();

    await login(page, 'Admin_01');
    await page.goto('/beneficiaries?name=Lito');
    await expect(page.locator('div.grid').filter({ hasText: 'Lito Bayang' }).first()).toContainText('N/A');
    // LGU's beneficiaries are the farmers whose LGU request was approved: Lito has asked for nothing yet.
    await page.goto('/interventions/lgu?name=Lito');
    await expect(page.getByText('No farmers here yet: a farmer is listed once LGU approves their request.')).toBeVisible();
});

test('recording a distribution lowers the stock', async ({ page }) => {
    await login(page, 'Encoder_03');
    await page.goto('/inventory');
    // Inventory table row: Item, Unit, Stock-In, Stock-Out, Balance ("33 · Low").
    const balance = async () => parseInt(await page.locator('div.grid').filter({ has: page.locator('span', { hasText: /^Certified Rice Seeds$/ }) })
        .first().locator('span').nth(4).innerText(), 10);
    const before = await balance();

    await login(page, 'DA_01');   // DA adds the intervention records (group, Dec 3)
    await page.goto('/intervention-records/create');
    await pickFarmer(page, 'Teresa Ibanez');   // no other spec gives her a program, so the run order does not matter
    await page.selectOption('[name=source]', 'da');
    await page.selectOption('[name=intervention_id]', { label: 'Certified Rice Seeds' });
    await page.fill('[name=quantity]', '1');
    await page.selectOption('[name=distribution_status]', 'distributed');
    await page.fill('[name=date_distributed]', TODAY);
    await page.getByRole('button', { name: 'Save Intervention Record' }).click();
    await expect(page.getByText('Intervention record saved.')).toBeVisible();

    await login(page, 'Encoder_03');
    await page.goto('/inventory');
    expect(await balance()).toBe(before - 1);
});

test('OMAG imports a masterlist', async ({ page }) => {
    const file = join(scratch, 'masterlist.csv');
    // A farmer no other spec imports, so the run order of the spec files does not matter.
    writeFileSync(file, 'Name,Birthdate,Barangay,RSBSA No.\nRomeo Kinaw,1981-06-11,Samoki,RSBSA-7101\n');

    await login(page, 'Admin_01');   // DA uploads its own list too, which also decides DA's waiting requests (MasterlistCheckTest)
    await page.goto('/import');
    await page.setInputFiles('input[name=file]', file);
    await expect(page.getByText('1 row matched automatically')).toBeVisible();
    await page.check('[name=consent]');
    await page.getByRole('button', { name: /Confirm & Import/ }).click();

    await expect(page.getByText('Imported 1 new profile, updated 0, added 0 intervention records.')).toBeVisible();
});

test('a damage report with a photo is filed and validated', async ({ page }) => {
    const photo = join(import.meta.dirname, 'fixtures', 'field-gps.jpg');   // GPS within 2 km of Ana's farm

    await login(page, 'Encoder_03');
    await page.goto('/damage-reports/create');
    await expect(page.getByText('Crisis:')).toBeVisible();
    await pickFarmer(page, 'Ana Dela Cruz');
    await page.selectOption('[name=crop_id]', { label: 'Rice' });
    await page.selectOption('[name=crop_stage]', 'vegetative');
    await page.fill('[name=total_area_ha]', '0.5');
    await page.setInputFiles('input[name="photos[]"]', photo);
    await page.getByRole('button', { name: 'Submit Damage Report' }).click();

    await expect(page.getByText('Damage report filed for Ana Dela Cruz.')).toBeVisible();
    const reportUrl = page.url();

    await login(page, 'Agritech_02');
    await page.goto(reportUrl);
    await page.getByRole('button', { name: 'Validate Report' }).click();
    await expect(page.getByText('Damage report validated.')).toBeVisible();
});

test('the administrator downloads a distribution report', async ({ page }) => {
    await login(page, 'Admin_01');
    await page.goto('/reports');
    const download = page.waitForEvent('download');
    await page.getByRole('button', { name: /Generate Report/ }).click();

    // The current cycle: other specs may have started a newer one than the sample 2026-Q3.
    expect((await download).suggestedFilename()).toMatch(/^agapay-report-\d{4}-q\d-all-\d{4}-\d{2}-\d{2}\.pdf$/);
    await page.goto('/reports');
    await expect(page.getByText('Generated Reports')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Download' }).first()).toBeVisible();
});
