const { chromium } = require("playwright");
(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.SENUBIA_CHROMIUM_BINARY || "/usr/bin/chromium",
    headless: true,
    args: ["--no-sandbox", "--single-process", "--no-zygote"],
  });
  const context = await browser.newContext();
  const page = await context.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  await page.goto("http://localhost:8090/");
  await page.locator("[name=email]").fill("admina@example.test");
  await page.locator("[name=password]").fill("TestPassword123!");
  await page.locator("#loginForm button.primary").click();
  await page.getByRole("heading", { name: "Panel institucional" }).waitFor();
  await page.waitForTimeout(800);
  if (await page.locator("#install-dialog").isVisible())
    await page.locator("#install-later").click();
  await page.locator("aside [data-arg=student]").click();
  await page.getByRole("heading", { name: "Alumnos", exact: true }).waitFor();
  await page.locator("[data-cmd=editResource]").first().click();
  await page.locator("#modal").waitFor({ state: "visible" });
  await page.locator("#modalCancel").click();
  await page.locator("aside [data-arg=payslip]").click();
  await page.getByRole("heading", { name: "Recibos de haberes" }).waitFor();
  await page.screenshot({
    path: require("path").join(
      process.env.SENUBIA_TEST_OUTPUT || "/tmp",
      "desktop.png",
    ),
    fullPage: true,
  });
  const footer = await page.locator("footer").innerText();
  if (footer !== "SENUBIA Una innovación de Electrónica Gambino")
    throw Error("Footer mismatch: " + footer);
  if (
    (await page.locator("footer a").getAttribute("href")) !==
    "https://electronicagambino.com/"
  )
    throw Error("Footer link mismatch");
  await page.setViewportSize({ width: 390, height: 844 });
  await page.locator("[data-cmd=menu]").first().click();
  await page.locator("aside.open").waitFor();
  await page.locator("aside [data-arg=fee]").click();
  await page.getByRole("heading", { name: "Cuotas de alumnos" }).waitFor();
  await page.screenshot({
    path: require("path").join(
      process.env.SENUBIA_TEST_OUTPUT || "/tmp",
      "mobile.png",
    ),
    fullPage: true,
  });
  await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
  const cacheUrls = await page.evaluate(async () => {
    const names = await caches.keys();
    return (
      await Promise.all(
        names.map(async (n) =>
          (await (await caches.open(n)).keys()).map((r) => r.url),
        ),
      )
    ).flat();
  });
  if (cacheUrls.some((u) => u.includes("api.php") || u.includes("file.php")))
    throw Error("Private data cached");
  // Comprueba también el acceso por subdominio institucional y el asistente de migración.
  const portal = page;
  await page.setViewportSize({ width: 1280, height: 900 });
  portal.on("pageerror", (e) => errors.push(e.message));
  await portal.goto("http://institution-a.localhost:8090/");
  await portal
    .getByRole("heading", { name: "Institution A", exact: true })
    .waitFor();
  await portal.locator("[name=email]").fill("admina@example.test");
  await portal.locator("[name=password]").fill("TestPassword123!");
  await portal.locator("#loginForm button.primary").click();
  await portal.getByRole("heading", { name: "Panel institucional" }).waitFor();
  await portal.waitForTimeout(800);
  if (await portal.locator("#install-dialog").isVisible())
    await portal.locator("#install-later").click();
  await portal.locator("aside [data-arg=migration]").click();
  await portal
    .getByRole("heading", { name: "Migración desde GENUBE" })
    .waitFor();
  await portal.locator("[data-cmd=startMigration]").click();
  await portal.locator("[name=kind]").selectOption("student");
  await portal
    .locator("#migrationFile")
    .setInputFiles({
      name: "example.csv",
      mimeType: "text/csv",
      buffer: Buffer.from(
        "external_id;name;document;active\nLEG-UI;UI Preview;987654321;true\n",
      ),
    });
  await portal.locator("#modalOK").click();
  await portal
    .getByRole("heading", { name: "Migración · Mapear columnas" })
    .waitFor();
  await portal.locator("[data-cmd=validateMigration]").click();
  await portal.waitForFunction(() =>
    document
      .querySelector("#migrationPreview")
      .textContent.includes('"new": 1'),
  );
  await portal.locator("#modalCancel").click();
  await page.goto("http://localhost:8090/");
  await page.getByRole("heading", { name: "Panel institucional" }).waitFor();
  await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
  await context.setOffline(true);
  await page.reload();
  await page.getByRole("heading", { name: "Estás sin conexión" }).waitFor();
  if (errors.length) throw Error(errors.join("\n"));
  console.log(
    "PASS desktop/mobile navigation, salary view, exact footer/link, institutional subdomain, migration wizard, service worker and offline fallback",
  );
  await browser.close();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
