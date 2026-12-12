// Reserved slots (R48): Hold for customer -> purple on the calendar -> public shows only "Reserved" -> click it: its own finalise page -> release (R68).
// Usage: BASE_URL=... OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/reserved.mjs
import { chromium } from 'playwright';
import assert from 'node:assert/strict';
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8000';
const browser = await chromium.launch({ ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}), headless: true, args: ['--no-sandbox'] });
const p = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
await p.goto(BASE + '/login'); await p.fill('#login', process.env.OWNER_LOGIN); await p.fill('#password', process.env.OWNER_PASSWORD); await p.click('button.btn'); await p.waitForURL('**/dashboard');
const date = new Date(Date.now() + 33 * 864e5).toISOString().slice(0, 10);
await p.goto(BASE + '/calendar?date=' + date);
await p.locator('.slot.available').first().click();
await p.waitForURL('**/bookings/create');
await p.fill('#mobile', '01811112222'); await p.fill('#name', 'Loyal Karim');
await p.getByRole('button', { name: /Hold for customer/ }).click();
await p.waitForURL('**/bookings?tab=held');
await p.getByText('Loyal Karim').first().waitFor();
assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'no horizontal scroll');
await p.goto(BASE + '/calendar?date=' + date);
assert.equal(await p.locator('.slot.reserved').count(), 1, 'one purple Reserved slot');
const pub = await (await browser.newContext()).newPage();
await pub.goto(BASE + '/slots?date=' + date);
const html = await pub.content();
assert.ok(html.includes('Reserved') && !html.includes('Loyal Karim') && !html.includes('01811112222'), 'public sees only the word Reserved');
// clicking the purple slot opens THIS reservation's finalise-and-pay page (not the whole Held list), with a Release button
await p.goto(BASE + '/calendar?date=' + date);
await p.locator('.slot.reserved').click();
await p.waitForURL(/\/reservations\/\d+\/book$/);
assert.equal(await p.inputValue('#name'), 'Loyal Karim');
assert.equal(await p.getByText('Held slots').count(), 0, 'not the list of all held slots');
await p.getByRole('button', { name: 'Confirm booking' }).waitFor();
assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'no horizontal scroll on the finalise page');
p.once('dialog', d => d.accept());
await p.getByRole('button', { name: 'Release this slot' }).click();
await p.waitForURL('**/calendar?date=' + date);
await p.getByText('The reservation was released').waitFor();
assert.equal(await p.locator('.slot.reserved').count(), 0, 'released, back on the calendar');
await browser.close();
console.log('reserved e2e: OK');
