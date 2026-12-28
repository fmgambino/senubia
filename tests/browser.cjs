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
  await page.locator("[name=accepted]").check();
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
    .getByRole("heading", { name: "Ingresar a SENUBIA", exact: true })
    .waitFor();
  await portal.locator("[name=email]").fill("admina@example.test");
  await portal.locator("[name=password]").fill("TestPassword123!");
  await portal.locator("[name=accepted]").check();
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
  // Paridad SITRA, calculadora, guía y actualización desde la pantalla real.
  await page.setViewportSize({width:1280,height:900});
  if(await page.getByRole('button',{name:'Registros',exact:true}).count())throw Error('Registros sigue visible');
  await page.locator('[data-cmd=toggleCalculator]').click();
  await page.locator('#calcInput').fill('10+5*2');
  await page.locator('#calcInput').press('Enter');
  if(await page.locator('.calc-result').innerText()!=='20')throw Error('Calculadora incorrecta');
  await page.locator('[name=calcPercent]').fill('10');
  await page.locator('[data-cmd=calcPercent][data-arg=discount]').click();
  if(await page.locator('.calc-result').innerText()!=='18')throw Error('Descuento incorrecto');
  await page.locator('[data-cmd=toggleAssistant]').click();
  await page.locator('#assistantForm [name=question]').fill('Decime Fer');
  await page.locator('#assistantForm button').click();
  await page.getByText('Listo, Fer. Voy a llamarte así en este dispositivo.',{exact:true}).waitFor();
  await page.locator('[data-cmd=startTour]').click();
  await page.locator('#tourDialog').waitFor();
  await page.locator('[data-cmd=tourEnd]').click();
  await page.locator('[data-cmd=logout]').first().click();
  await page.locator('#loginForm').waitFor();
  await page.locator('[name=email]').fill('root@example.test');
  await page.locator('[name=password]').fill('TestPassword123!');
  await page.locator('[name=accepted]').check();
  await page.locator('#loginForm button.primary').click();
  await page.getByRole('heading',{name:'Panel institucional',exact:true}).waitFor();
  if(await page.locator('#install-dialog').isVisible())await page.locator('#install-later').click();
  await page.locator('aside [data-arg=shield]').click();
  await page.getByRole('heading',{name:'Roles y Perfiles',exact:true}).waitFor();
  await page.locator('aside [data-arg=notice]').click();
  await page.getByRole('heading',{name:'Notificaciones',exact:true}).waitFor();
  await page.getByRole('heading',{name:'Aviso global',exact:true}).waitFor();
  await page.locator('aside [data-arg=audit]').click();
  await page.getByRole('heading',{name:'Auditoría',exact:true}).waitFor();
  await page.locator('#auditFilters [name=q]').fill('auth.login');
  await page.locator('#auditFilters button.primary').click();
  await page.getByRole('heading',{name:'Auditoría',exact:true}).waitFor();
  await page.locator('aside [data-arg=statistics]').click();
  await page.getByRole('heading',{name:'Estadísticas PWA',exact:true}).waitFor();
  await page.getByRole('heading',{name:'Servidor y almacenamiento',exact:true}).waitFor();
  await page.locator('[data-cmd=refreshStatistics]').click();
  await page.getByRole('heading',{name:'Estadísticas PWA',exact:true}).waitFor();
  await page.screenshot({path:require('path').join(process.env.SENUBIA_TEST_OUTPUT,'statistics.png'),fullPage:true});
  await page.locator('aside [data-cmd=collapse]').click();
  if(await page.locator('.aside-version').isVisible())throw Error('Versión visible con lateral contraído');
  if(await page.locator('.connection-label').isVisible())throw Error('Conexión visible con lateral contraído');
  if(await page.locator('aside [data-cmd=install] span').isVisible())throw Error('Texto instalar visible contraído');
  if(await page.locator('aside [data-cmd=collapse] span').isVisible())throw Error('Texto contraer visible contraído');
  await page.screenshot({path:require('path').join(process.env.SENUBIA_TEST_OUTPUT,'collapsed.png')});
  await page.locator('aside [data-cmd=collapse]').click();
  await page.locator('aside [data-arg=settings]').click();
  await page.getByRole('heading',{name:'Configuraciones',exact:true}).waitFor();
  await page.locator('[data-cmd=systemTab][data-arg=Actualizaciones]').click();
  await page.locator('#patchFile').setInputFiles(require('path').join(process.env.SENUBIA_TEST_OUTPUT,'ui-update.zip'));
  await page.locator('[data-cmd=previewPatch]').click();
  await page.locator('[data-cmd=applyPatch]').waitFor();
  await page.locator('[data-cmd=applyPatch]').click();
  await page.locator('#editForm [name=password]').fill('TestPassword123!');
  await page.locator('#modalOK').click();
  await page.waitForFunction(()=>document.querySelector('.aside-version')?.textContent.includes('0.2.2'));
  if(await page.locator('#install-dialog').isVisible())await page.locator('#install-later').click();
  await page.locator('aside [data-arg=settings]').click();
  await page.locator('[data-cmd=systemTab][data-arg=Actualizaciones]').click();
  await page.locator('[data-cmd=rollbackPatch]').click();
  await page.locator('#editForm [name=password]').fill('TestPassword123!');
  await page.locator('#modalOK').click();
  await page.waitForFunction(()=>document.querySelector('.aside-version')?.textContent.includes('0.2.1'));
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
