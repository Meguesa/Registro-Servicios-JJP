// Browser regression tests using synthetic records. Never call production.
const {test}=require("node:test");
const assert=require("node:assert/strict");
const fs=require("node:fs");
const os=require("node:os");
const path=require("node:path");
const {execFileSync}=require("node:child_process");
const {chromium}=require("playwright");

const root=path.resolve(__dirname,"..");
const base="http://registro.test/registro-servicios/";
const mockRoot=fs.mkdtempSync(path.join(os.tmpdir(),"rs-ux-"));
fs.mkdirSync(path.join(mockRoot,"includes"));
fs.writeFileSync(path.join(mockRoot,"includes","bootstrap.php"),
  "<?php function portal_require_authentication(){} function portal_user(){return ['name'=>'Usuario de prueba','email'=>'prueba@example.invalid'];}");
function renderPage(name,query={}){
  const php="$_SERVER['DOCUMENT_ROOT']=$argv[1]; $_SERVER['REQUEST_URI']='/registro-servicios/'.$argv[2]; $_GET=json_decode($argv[3],true); require $argv[4];";
  return execFileSync("php",["-r",php,mockRoot,name,JSON.stringify(query),path.join(root,name)],{encoding:"utf8"});
}
const published={
  itemId:999,numeroReferencia:"QA-001",fallecido:"NOMBRE DE PRUEBA CON APELLIDOS COMPUESTOS",
  servicio:"Cremación Directa (con velación)",ubicacion:"Capillas Churubusco",fechaServicio:"2026-11-28T12:00:00"
};
async function makePage(browser,area,width=390){
  const context=await browser.newContext({viewport:{width,height:900}});
  const page=await context.newPage();
  const errors=[];
  const requests=[];
  let responseMode="success";
  page.on("pageerror",e=>errors.push(e.message));
  await page.route("**/*",async route=>{
    const url=new URL(route.request().url());
    if(url.hostname!=="registro.test"){
      // Offline substitutes only for existing UI dependencies, never use real network.
      if(url.pathname.endsWith("qrcode.min.js")){
        return route.fulfill({contentType:"application/javascript",body:"window.QRCode=function(holder){const c=document.createElement('canvas'); c.width=c.height=64; holder.append(c);};window.QRCode.CorrectLevel={M:0};"});
      }
      if(url.pathname.includes("flatpickr")){
        return route.fulfill({contentType:"application/javascript",body:"window.flatpickr=function(){};window.flatpickr.l10ns={es:{}};window.flatpickr.localize=function(){};"});
      }
      return route.abort();
    }
    const file=url.pathname.split("/registro-servicios/")[1]||"";
    if(["capillas.php","parque.php","mis-servicios.php"].includes(file)){
      return route.fulfill({contentType:"text/html; charset=utf-8",body:renderPage(file,Object.fromEntries(url.searchParams))});
    }
    if(/^assets\/(js|css)\//.test(file)&&fs.existsSync(path.join(root,file))){
      return route.fulfill({contentType:file.endsWith(".js")?"application/javascript":"text/css",body:fs.readFileSync(path.join(root,file))});
    }
    if(file==="api/mis-servicios-api.php"){
      return route.fulfill({json:{ok:true,drafts:[],published:[published],sync:{ok:true},draftStorage:{ok:true}}});
    }
    if(file==="api/registro-servicio.php"||file==="api/registro-parque.php"){
      requests.push({file,body:route.request().postData()});
      if(responseMode==="invalid")return route.fulfill({status:422,json:{ok:false,message:"Falta el campo obligatorio: fallecido."}});
      return route.fulfill({status:201,json:{ok:true,itemId:999,modified:false,calendar:{enabled:true,created:true},
        plate:{required:false},plateEmail:{enabled:false},letter:{required:false},
        email:{enabled:true,sent:area==="parque",error:area==="capillas"?"Error de prueba":null},
        esquela:{created:true,fileName:"Esquela_999.jpg",qrGenerated:true},tellmebye:{triggered:true,mode:"prueba"}}});
    }
    if(file==="api/publicado-detalle.php"){
      return route.fulfill({contentType:"text/html",body:"<h1>Visor de prueba, sin datos reales</h1>"});
    }
    return route.abort();
  });
  return {page,context,requests,errors,setMode:value=>responseMode=value};
}
const capillas={
  numeroReferencia:"QA-001",servicio:"Inhumación",ubicacion:"Domicilio",
  inicio:"2026-11-28T14:00:00",termino:"2026-11-29T14:00:00",
  prevision:"Uso Inmediato",tipoAtaud:"Ataud Madera Basico",numeroServicio:"QA-001",
  titular:"TITULAR DE PRUEBA",fallecido:"PERSONA DE PRUEBA",sexo:"Femenino",
  fechaNacimiento:"01/01/1950",fechaDefuncion:"2026-11-28T10:00:00",
  destinoFinal:"PARQUE DE PRUEBA",embalsamador:"No Aplica",rescate1:"PRUEBA",
  ubicacionRescate:"DOMICILIO DE PRUEBA",motivo:"PRUEBA",precioVenta:0,
  serviciosExtra:[]
};
const parque={
  fechaInicio:"28/11/2026",horaInicio:"14:00",fechaFin:"28/11/2026",horaFin:"16:00",
  velacion:"Capilla Churubusco",previsionUsoInmediato:"Prevision",tipoServicio:"Inhumación",
  servicio:"Basico",asistenteFunerarioTexto:"PRUEBA",seccion:"ORO",manzana:"A",numLoteNicho:"1",
  destape:"Primero",tipoPlaca:"Granito",titular:"TITULAR DE PRUEBA",fallecido:"PERSONA DE PRUEBA",
  parentescoTitular:"Familiar",fechaNacimiento:"01/01/1950",fechaDefuncion:"28/11/2026",
  estatusLiquidacion:"Liquidado"
};

test("Capillas y Parque: validación global, error de API, confirmación, nuevo registro",async()=>{
  const browser=await chromium.launch({headless:true});
  try{
    for(const area of ["capillas","parque"]){
      const {page,context,requests,errors,setMode}=await makePage(browser,area);
      try{
        await page.goto(base+area+".php?nuevo=1");
        await page.evaluate(({area,values})=>{
          if(area==="capillas"){
            rsApplyDraftPayload(values);
            form.elements.namedItem("fallecido").value="";
            form.elements.namedItem("precioVenta").value="";
            showWizardStep(4);
          }else{
            applyParqueDraft(values);
            form.elements.namedItem("fallecido").value="";
            form.elements.namedItem("estatusLiquidacion").value="";
            showStep(4);
          }
        },{area,values:area==="capillas"?capillas:parque});
        await page.locator("#submitBtn").click();
        const validation=page.locator("#rsValidationSummary");
        await validation.waitFor();
        assert.match(await validation.innerText(),/Fallecido/i);
        assert.match(await validation.innerText(),area==="capillas"?/Precio de Venta/i:/Estatus de Liquidación/i);
        if(area==="capillas")assert.doesNotMatch(await validation.innerText(),/Sala|Tiempo de Capillas/);
        assert.equal(requests.length,0);
        assert.equal(await page.locator(".wizard-panel.active").count(),1);
        await validation.getByRole("button",{name:/Fallecido/i}).click();
        assert.equal(await page.locator('[name="fallecido"]').evaluate(el=>document.activeElement===el),true);

        // Refill all required values using the existing draft restoration paths.
        await page.evaluate(({area,values})=>{
          if(area==="capillas"){rsApplyDraftPayload(values);showWizardStep(4);}
          else{applyParqueDraft(values);showStep(4);}
        },{area,values:area==="capillas"?capillas:parque});
        setMode("invalid");
        await page.locator("#submitBtn").click();
        await page.locator("#rsValidationSummary").waitFor();
        assert.match(await page.locator("#rsValidationSummary").innerText(),/servidor/i);
        assert.equal(requests.length,1);
        assert.equal(await page.locator('[name="fallecido"]').inputValue(),"PERSONA DE PRUEBA");
        assert.equal(await page.locator(".rs-confirmation").count(),0);
        setMode("success");
        await page.evaluate(a=>a==="capillas"?showWizardStep(4):showStep(4),area);
        await page.locator("#submitBtn").click();
        const confirmation=page.locator(".rs-confirmation");
        await confirmation.waitFor();
        assert.match(await confirmation.innerText(),/Servicio registrado correctamente/);
        assert.match(await confirmation.innerText(),/999/);
        assert.equal(await page.locator("form").isVisible(),false);
        assert.equal(await page.locator("#saveDraftBtn").isVisible(),false);
        assert.equal(requests.length,2);
        if(area==="capillas")assert.match(await confirmation.innerText(),/Correo: ERROR/);
        assert.equal(await confirmation.getByRole("link",{name:"Ir a servicios publicados"}).getAttribute("href"),"mis-servicios.php?area="+area+"&view=published");
        await confirmation.getByRole("link",{name:"Registrar nuevo servicio"}).click();
        await page.locator("form").waitFor();
        assert.equal(await page.locator('[name="fallecido"]').inputValue(),"");
        assert.equal(await page.locator("#draftId").inputValue(),"");
        assert.equal(await page.locator("#editItemId").inputValue(),"");
        assert.deepEqual(errors,[]);
      }finally{await context.close();}
    }
  }finally{await browser.close();}
});

test("Listado responsive: datos completos, botones sin desbordar y visor en misma pestaña",async()=>{
  const browser=await chromium.launch({headless:true});
  try{
    for(const width of [320,390,768,1440]){
      const {page,context,errors}=await makePage(browser,"capillas",width);
      try{
        await page.goto(base+"mis-servicios.php?area=parque&view=published");
        const card=page.locator(".published-card");
        await card.waitFor();
        assert.match(await card.innerText(),/NOMBRE DE PRUEBA CON APELLIDOS COMPUESTOS/);
        assert.equal(await page.locator('[data-view="published"]').evaluate(el=>el.classList.contains("active")),true);
        const layout=await card.evaluate(el=>{
          const bounds=el.getBoundingClientRect(), buttons=[...el.querySelectorAll(".service-actions > *")];
          const fields=[...el.querySelectorAll(".service-field strong")];
          return {
            buttons:buttons.length,
            allInside:buttons.every(b=>{const r=b.getBoundingClientRect();return r.left>=bounds.left-1&&r.right<=bounds.right+1&&r.height>=43&&b.scrollWidth<=b.clientWidth+1;}),
            noTruncation:fields.every(f=>getComputedStyle(f).whiteSpace!=="nowrap"&&f.scrollWidth<=f.clientWidth+1),
            columns:getComputedStyle(el.querySelector(".service-actions")).gridTemplateColumns.split(" ").length
          };
        });
        assert.equal(layout.buttons,4);
        assert.equal(layout.allInside,true,JSON.stringify({width,layout}));
        assert.equal(layout.noTruncation,true,JSON.stringify({width,layout}));
        if(width<=760)assert.equal(layout.columns,2);
        assert.equal(await card.getByRole("link",{name:"Ver tablas"}).getAttribute("target"),null);
        assert.equal(await card.getByRole("link",{name:"Ver documentos"}).getAttribute("target"),null);
        await card.getByRole("link",{name:"Ver documentos"}).click();
        assert.match(page.url(),/area=parque.*documentos=1/);
        await page.goBack();
        await card.waitFor();
        assert.equal(await page.locator('[data-view="published"]').evaluate(el=>el.classList.contains("active")),true);
        assert.deepEqual(errors,[]);
      }finally{await context.close();}
    }
    const php=fs.readFileSync(path.join(root,"api/publicado-detalle.php"),"utf8");
    assert.equal((php.match(/Regresar a servicios publicados/g)||[]).length,2);
    assert.equal((php.match(/mis-servicios\.php\?area=/g)||[]).length,2);
    assert.equal((php.match(/&amp;view=published/g)||[]).length,2);
  }finally{await browser.close();}
});
process.on("exit",()=>fs.rmSync(mockRoot,{recursive:true,force:true}));
