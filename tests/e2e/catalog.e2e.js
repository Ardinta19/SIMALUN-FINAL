import { test } from '@e2e-dev/web';
import { expect } from 'e2e';

test('halaman katalog dapat dibuka', async ({ app, browser }) => {
    await app.open('/');
    await expect(browser.locator('body')).toBeVisible();
});
