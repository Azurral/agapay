import { test, expect } from '@playwright/test';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// The process between offices, walked by each office's own account (panel, Dec 4). Recorded on video for the defense.
test.use({ video: 'on' });

const PASSWORD = process.env.AGAPAY_SEED_PASSWORD ?? 'Agapay@2026';
const scratch = mkdtempSync(join(tmpdir(), 'agapay-process-'));

async function login(page, username) {
    await page.waitForLoadState('networkidle');
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#username', username);
    await page.fill('#password', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL('**/dashboard');
}

async function pickFarmer(page, name) {
    await page.getByPlaceholder(/Search by name|^Name$/).fill(name);
    await page.getByRole('button', { name: new RegExp(name) }).first().click();
}

/** From Home's To do list, opens the item with this text and checks its action. */
async function openTodo(page, text, action) {
    const task = page.locator('[data-todo] a').filter({ hasText: text }).first();
    await expect(task).toContainText(action);
    await task.click();
}

/**
 * Signs (or receives) the AR the way a person does: the button opens the AR document beside a signature pad, the
 * signature is drawn with the mouse, then the window's own button saves it.
 */
async function signAr(page, action) {
    await page.getByRole('button', { name: action }).first().click();
    const dialog = page.getByRole('dialog', { name: new RegExp(`^${action}`) });
    await expect(dialog.locator('iframe')).toBeVisible();
    const save = dialog.getByRole('button', { name: action });
    await expect(save).toBeDisabled();

    const pad = dialog.getByLabel(/Signature pad/);
    const box = await pad.boundingBox();
    await page.mouse.move(box.x + box.width * 0.15, box.y + box.height * 0.6);
    await page.mouse.down();
    for (const [x, y] of [[0.25, 0.3], [0.35, 0.7], [0.45, 0.35], [0.6, 0.65], [0.75, 0.4], [0.85, 0.55]]) {
        await page.mouse.move(box.x + box.width * x, box.y + box.height * y, { steps: 6 });
    }
    await page.mouse.up();

    await expect(save).toBeEnabled();
    await save.click();
}

test('a DA request goes OMAG → APCO → DA, then its receipt goes OMAG → APCO → DA', async ({ page }) => {
    // The farmer asks OMAG (no crisis: no photos needed).
    await login(page, 'Encoder_03');
    await page.goto('/assistance-requests/create');
    await pickFarmer(page, 'Rosa Mendez');
    await page.selectOption('[name=source]', 'da');
    await page.selectOption('[name=intervention_id]', { label: 'Certified Rice Seeds' });
    await page.fill('[name=reason]', 'Planting season');
    await page.getByRole('button', { name: 'File Request' }).click();
    await expect(page.getByText('Request filed for Rosa Mendez. OMAG checks it next.')).toBeVisible();

    // OMAG checks it and sends it to APCO.
    await login(page, 'Agritech_02');
    await page.goto('/requests');   // "Waiting for my office" (the sample data gives OMAG more than the To do list shows)
    await page.locator('div.grid').filter({ hasText: 'Rosa Mendez' }).filter({ hasText: 'Certified Rice Seeds' }).first().getByRole('link', { name: /Open/ }).click();
    await expect(page.locator('[aria-current=step]')).toContainText('OMAG checks');
    await page.getByRole('button', { name: 'Send to APCO' }).click();
    await expect(page.getByText(/Waiting for Provincial Agricultural Program Coordinating Office/).first()).toBeVisible();

    // APCO screens it and asks a question on the request.
    await login(page, 'APCO_01');
    await openTodo(page, 'Rosa Mendez - Certified Rice Seeds', 'Screen for DA');
    await page.fill('[name=body]', 'RSBSA No. checked against the provincial list.');
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await page.getByRole('button', { name: 'Send to DA' }).click();

    // DA approves: Rosa is put on the program.
    await login(page, 'DA_01');
    await expect(page.getByRole('button', { name: /Notifications \(\d+ unread\)/ })).toBeVisible();
    await openTodo(page, 'Rosa Mendez - Certified Rice Seeds', 'Approve or deny');
    await expect(page.getByText('RSBSA No. checked against the provincial list.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(page.getByText('Rosa Mendez - Certified Rice Seeds: Approved.')).toBeVisible();

    // Claiming day: the farmers' signed sheet is uploaded, then the receipt goes OMAG → APCO → DA.
    await login(page, 'Agritech_02');
    await page.goto('/receipts?show=all');
    await page.locator('div.grid').filter({ hasText: 'DA - Certified Rice Seeds' }).first().getByRole('link', { name: /Open/ }).click();
    const receiptUrl = page.url();
    await page.getByRole('link', { name: 'Open the claiming day' }).click();
    const sheet = join(scratch, 'signed.pdf');
    writeFileSync(sheet, '%PDF-1.4\n% signed sheet\n');
    const input = page.getByLabel('Signed sheet for Certified Rice Seeds').first();
    await input.setInputFiles(sheet);
    await input.locator('xpath=ancestor::form').getByRole('button', { name: 'Upload signed' }).click();
    await expect(page.getByText(/Signed sheet saved for DA - Certified Rice Seeds/)).toBeVisible();
    await page.goto(receiptUrl);
    await signAr(page, 'Sign the AR');
    await expect(page.locator('img[alt*="signature"]')).toHaveCount(1);

    await login(page, 'APCO_01');
    await openTodo(page, 'Certified Rice Seeds', 'Sign the AR');
    await signAr(page, 'Sign the AR');

    await login(page, 'DA_01');
    await openTodo(page, 'Certified Rice Seeds', 'Receive the AR');
    await signAr(page, 'Receive the AR');
    await expect(page.getByText(/: Received\./)).toBeVisible();
    await expect(page.locator('img[alt*="signature"]')).toHaveCount(3);
    await expect(page.locator('[aria-current=step]')).toHaveCount(0);
});

test('an LGU request goes OMAG → LGU, which approves it', async ({ page }) => {
    await login(page, 'Agritech_02');
    await page.goto('/requests');
    const row = page.locator('div.grid').filter({ hasText: 'LGU - Emergency Seedlings' }).first();
    await row.getByRole('link', { name: /Open/ }).click();
    await page.getByRole('button', { name: 'Send to LGU' }).click();

    await login(page, 'LGU_01');
    await openTodo(page, 'Emergency Seedlings', 'Confirm if LGU has it');
    await expect(page.locator('[aria-current=step]')).toContainText('LGU confirms');
    await page.getByRole('button', { name: 'Available: approve' }).click();
    await expect(page.getByText(/Emergency Seedlings: Approved\./)).toBeVisible();
});

test('each office reads how the process works', async ({ page }) => {
    await login(page, 'Brgy_Samoki_01');
    await page.getByRole('link', { name: /How it works/ }).first().click();
    await expect(page.getByText('Request for a DA program')).toBeVisible();
    await expect(page.getByText('Barangay Samoki · Barangay Secretary')).toBeVisible();
});
