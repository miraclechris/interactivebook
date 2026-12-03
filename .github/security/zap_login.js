// Logs a user in to a Moodle site with a real browser and prints their session cookie,
// for the ZAP scan in .github/workflows/security.yml. CI only.
// Usage: node zap_login.js <wwwroot> <username> <password>
const { chromium } = require('playwright');

(async () => {
    const [wwwroot, username, password] = process.argv.slice(2);
    const browser = await chromium.launch();
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(wwwroot + '/login/index.php');
    await page.fill('#username', username);
    await page.fill('#password', password);
    await page.click('#loginbtn');
    await page.waitForLoadState('load');
    const cookie = (await context.cookies()).find(c => c.name.startsWith('MoodleSession'));
    if (!cookie || page.url().includes('/login/')) {
        console.error('Login failed for ' + username);
        process.exit(1);
    }
    console.log(cookie.name + '=' + cookie.value);
    await browser.close();
})();
