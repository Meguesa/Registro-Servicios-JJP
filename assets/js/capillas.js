const SERVICIOS=["Cremación","Cremación Directa (con velación)","Cremación Directa (sin velación)","Inhumación","Inhumación Directa","RA - Inhumacion","Renta de Capillas","Velación a Domicilio","Deposito Cenizas","Resguardo Urna","Traslado","Aniversario Luctuoso"];
const UBICACIONES=["Apodaca","Churubusco","Crematorio","Parque JdJP","Domicilio"];
const SALAS=["Sala 1","Sala 2","Sala 3"];
const TIEMPOS=["4H","6H","12H","24H"];
const PREVISION=["Previsión","Uso Inmediato"];
const ATAUDES=["Ataud Madera Basico","Ataud Madera de Lujo","Ataud Madera Exclusivo","Ataud Metalico Basico","Ataud Metalico Exclusivo","Ataud Metalico Intermedio","Ataud Metalico Jumbo","Urna Basica","Urna Madera","Urna Madera RA","Urna Marmol"];
const EMBALSAMADORES=["Bibi","No Aplica","Otro"];
const EXTRAS=["Misa y Coro","Flores","Cobro por Enfermedad","Horas Extras","Cambio de Ataud","Cambio a Cremacion","Cambio de Capilla","Cambio de Urna","Traslado","Resguardo","Retiro de Marcapasos","Sobrepeso","Destape","Impuestos","No Aplica"];
const CODIGO_SERVICIO={"Inhumación":"VI","Cremación":"VC","Cremación Directa (con velación)":"CD","Cremación Directa (sin velación)":"CD","Inhumación Directa":"ID","Renta de Capillas":"RENTCAP","Velación a Domicilio":"VD"};
const CODIGO_ATAUD={"Ataud Madera Basico":"ATMADBA","Ataud Madera de Lujo":"ATMADLX","Ataud Madera Exclusivo":"ATMADEX","Ataud Metalico Basico":"ATMETBA","Ataud Metalico Exclusivo":"ATMETEX","Ataud Metalico Intermedio":"ATMETEX","Ataud Metalico Jumbo":"ATMETEX","Urna Basica":"URNABAS","Urna Marmol":"URNABAS","Urna Madera":"URNABAS","Urna Madera RA":"URNABAS"};

function fill(id,items,placeholder="Seleccionar"){
  const el=document.getElementById(id);
  if(!el)return;

  if(!el.multiple){
    el.innerHTML="";
    const ph=document.createElement("option");
    ph.value="";
    ph.textContent=placeholder;
    ph.disabled=true;
    ph.hidden=true;
    ph.selected=true;
    el.appendChild(ph);
  }

  items.forEach(v=>{
    const o=document.createElement("option");
    o.value=v;
    o.textContent=v;
    el.appendChild(o);
  });
}
fill("servicio",SERVICIOS,"Ej. Inhumación, Cremación");
fill("ubicacion",UBICACIONES,"Ej. Churubusco, Apodaca");
fill("sala",SALAS,"Ej. Sala 1");
fill("tiempoCapillas",TIEMPOS,"Ej. 12H");
fill("prevision",PREVISION,"Ej. Uso Inmediato");
fill("tipoAtaud",ATAUDES,"Ej. Ataud Madera Basico");
fill("embalsamador",EMBALSAMADORES,"Ej. Bibi");
fill("serviciosExtra",EXTRAS,"");

const form=document.getElementById("capillasForm");

/* UX de publicación: validación visible y confirmación persistente. */
let rsUxPublished=false;
function rsUxNode(tag,text,className){
  const el=document.createElement(tag);
  if(text)el.textContent=text;
  if(className)el.className=className;
  return el;
}
function rsUxFieldLabel(el){
  const label=el.closest("label")||Array.from(form.querySelectorAll("label[for]")).find(l=>l.htmlFor===el.id);
  const direct=label?Array.from(label.childNodes).filter(n=>n.nodeType===3).map(n=>n.textContent.trim()).filter(Boolean).join(" "):"";
  let title=direct||label?.querySelector("strong")?.textContent||el.getAttribute("aria-label")||el.name||el.id||"Campo obligatorio";
  if(el.id.endsWith("__date"))title+=" (fecha)";
  if(el.id.endsWith("__time"))title+=" (hora)";
  return title;
}
function rsUxInvalidFields(scope){
  return Array.from(scope.querySelectorAll("input,select,textarea")).filter(el=>{
    if(el.disabled||el.type==="hidden"||el.closest(".hidden,[hidden]")||!el.willValidate)return false;
    return (el.required||el.validity?.customError)&&(!el.checkValidity()||(el.required&&typeof el.value==="string"&&!el.value.trim()));
  });
}
function rsUxClearValidation(){
  form.querySelector("#rsValidationSummary")?.remove();
  form.querySelectorAll("[data-rs-invalid]").forEach(el=>{
    el.removeAttribute("data-rs-invalid");
    el.removeAttribute("aria-invalid");
  });
}
function rsUxShowValidation(fields,showStep,panelList,message="Completa o corrige los siguientes campos para continuar."){
  rsUxClearValidation();
  const summary=rsUxNode("section","","rs-validation-summary");
  summary.id="rsValidationSummary";
  summary.setAttribute("role","alert");
  summary.tabIndex=-1;
  summary.append(rsUxNode("h2","Revisa la información del servicio"),rsUxNode("p",message));
  const list=rsUxNode("ul");
  const all=panelList();
  const go=el=>{
    const index=all.indexOf(el.closest(".wizard-panel"));
    if(index>=0)showStep(index);
    el.focus({preventScroll:true});
    el.scrollIntoView({block:"center",behavior:"smooth"});
  };
  fields.forEach(el=>{
    el.setAttribute("data-rs-invalid","1");
    el.setAttribute("aria-invalid","true");
    const item=rsUxNode("li");
    const step=all.indexOf(el.closest(".wizard-panel"));
    const action=rsUxNode("button",(step>=0?"Paso "+(step+1)+" · ":"")+rsUxFieldLabel(el));
    action.type="button";
    action.addEventListener("click",()=>go(el));
    item.append(action);
    if(el.validationMessage&&!el.validity?.valueMissing)item.append(rsUxNode("span"," — "+el.validationMessage));
    list.append(item);
  });
  if(fields.length)summary.append(list);
  form.prepend(summary);
  if(fields.length){
    const index=all.indexOf(fields[0].closest(".wizard-panel"));
    if(index>=0)showStep(index);
  }
  summary.focus({preventScroll:true});
  summary.scrollIntoView({block:"center",behavior:"smooth"});
}
function rsUxValidate(scope,showStep,panelList){
  const fields=rsUxInvalidFields(scope);
  if(!fields.length){rsUxClearValidation();return true;}
  rsUxShowValidation(fields,showStep,panelList);
  return false;
}
function rsUxShowRequestError(error,showStep,panelList){
  const message=String(error?.message||error);
  const match=message.match(/Falta el campo (?:obligatorio(?: de crematorio)?|de reubicacion):\s*([A-Za-z0-9_]+)/i);
  const names=match?(match[1]==="fechaHoraInicio"?["fechaInicio","horaInicio"]:match[1]==="fechaHoraFin"?["fechaFin","horaFin"]:[match[1]]):(/Nombre de Familia es obligatorio/i.test(message)?["nombreFamilia"]:[]);
  const fields=[];
  names.forEach(name=>{
    const el=form.elements.namedItem(name);
    if(!el||typeof el.closest!=="function")return;
    if(el.dataset.jdjpSplit==="1"){
      [el.dataset.dateInputId,el.dataset.timeInputId].forEach(id=>{
        const part=document.getElementById(id);
        if(part&&!part.closest(".hidden,[hidden]"))fields.push(part);
      });
    }else if(!el.closest(".hidden,[hidden]")&&el.type!=="hidden")fields.push(el);
  });
  rsUxShowValidation(fields,showStep,panelList,fields.length
    ?"Revisa los campos indicados por el servidor antes de registrar."
    :"No fue posible confirmar el registro: "+message+". Antes de reintentar, verifica Mis servicios > Publicados para evitar duplicados. Puedes conservar la captura como borrador.");
}
function rsUxShowConfirmation(result,lines,area){
  const card=rsUxNode("section","","rs-confirmation");
  card.setAttribute("role","status");
  card.tabIndex=-1;
  const title=result.modified===true?"Servicio modificado correctamente":"Servicio registrado correctamente";
  card.append(rsUxNode("div","✓","rs-confirmation-mark"),rsUxNode("h2",title),rsUxNode("p","ID de SharePoint: "+String(result.itemId||"—"),"rs-confirmation-id"));
  const warnings=lines.filter(line=>/ERROR|NO ENVIADO|NO CREADO|NO DISPARADO|PROCESANDO EN SEGUNDO PLANO/i.test(line));
  card.append(rsUxNode("p",warnings.length
    ?"El registro quedó guardado. Revisa los avisos o procesos pendientes antes de reenviar notificaciones."
    :"El registro quedó guardado. Consulta el detalle de los procesos realizados."));
  if(warnings.length){
    const list=rsUxNode("ul","","rs-confirmation-warnings");
    warnings.forEach(line=>list.append(rsUxNode("li",line)));
    card.append(list);
  }
  const actions=rsUxNode("div","","rs-confirmation-actions");
  const next=rsUxNode("a","Registrar nuevo servicio","primary-button");
  next.href=(area==="parque"?"parque.php":"capillas.php")+"?nuevo=1";
  const back=rsUxNode("a","Ir a servicios publicados","secondary-button");
  back.href="mis-servicios.php?area="+encodeURIComponent(area)+"&view=published";
  actions.append(next,back);
  card.append(actions);
  const details=rsUxNode("details","","rs-confirmation-details");
  details.append(rsUxNode("summary","Ver detalle del registro"));
  const log=rsUxNode("ul");
  lines.slice(1).forEach(line=>log.append(rsUxNode("li",line)));
  details.append(log);
  card.append(details);
  rsUxClearValidation();
  form.before(card);
  form.classList.add("hidden");
  document.querySelector(".wizard-steps")?.classList.add("hidden");
  card.focus({preventScroll:true});
  card.scrollIntoView({block:"center",behavior:"smooth"});
}
/* Fin UX de publicación */

const servicio=document.getElementById("servicio");
const ubicacionServicio=document.getElementById("ubicacion");
const exequia=document.getElementById("llevaExequia");
const tipoAtaud=document.getElementById("tipoAtaud");
const numeroServicio=document.getElementById("numeroServicio");
const extrasSelect=document.getElementById("serviciosExtra");
const precioVenta=document.getElementById("precioVenta");
const extrasMontos=document.getElementById("extrasMontos");
const prevision=document.getElementById("prevision");
const previsionViOpcionCremacion=document.getElementById("previsionViOpcionCremacion");

EXTRAS.filter(x=>x!=="No Aplica").forEach(x=>{
  const wrap=document.createElement("label");
  wrap.className="extra-item";
  wrap.dataset.extra=x;
  wrap.textContent=x;
  const input=document.createElement("input");
  input.type="number";
  input.min="0";
  input.step="0.01";
  input.placeholder="Ej. 1500.00";
  input.dataset.extraInput=x;
  wrap.appendChild(input);
  extrasMontos.appendChild(wrap);
});

function selectedExtras(){
  return Array.from(extrasSelect.selectedOptions).map(o=>o.value);
}
function setRequired(id,on){
  const el=document.getElementById(id);
  if(el) el.required=!!on;
}
function toggle(id,on){
  const el=document.getElementById(id);
  if(el) el.classList.toggle("hidden",!on);
}
function calcAge(){
  const n=document.getElementById("fechaNacimiento").value;
  const d=document.getElementById("fechaDefuncion").value;
  const out=document.getElementById("edad");
  if(!n||!d){out.value="";return;}
  const parseDate=(value,withTime)=>{
    if(value.includes("/")){
      const parts=value.trim().split(" ");
      const dp=parts[0].split("/");
      if(dp.length!==3)return null;
      let hh=0,mm=0;
      if(withTime&&parts[1]){
        const tp=parts[1].split(":");
        hh=Number(tp[0]||0);mm=Number(tp[1]||0);
      }
      const result=new Date(Number(dp[2]),Number(dp[1])-1,Number(dp[0]),hh,mm,0,0);
      return Number.isNaN(result.getTime())?null:result;
    }
    const result=new Date(withTime?value:value+"T00:00:00");
    return Number.isNaN(result.getTime())?null:result;
  };
  const birth=parseDate(n,false);
  const death=parseDate(d,true);
  if(!birth||!death){out.value="";return;}
  let age=death.getFullYear()-birth.getFullYear();
  const birthday=new Date(death.getFullYear(),birth.getMonth(),birth.getDate());
  if(birthday>death) age--;
  out.value=Math.max(0,age);
}
function updateRules(){
  const svc=servicio.value;
  // Ubicacion y tipo de servicio son independientes. Domicilio aplica
  // tanto para Inhumacion como Cremacion u otros servicios.
  const sinVelacion=svc==="Cremación Directa (sin velación)";
  const domicilio=ubicacionServicio?.value==="Domicilio";
  const renta=svc==="Renta de Capillas";
  const crem=["Cremación","Cremación Directa (con velación)","Cremación Directa (sin velación)"].includes(svc);
  const requierePlaca=document.getElementById("requierePlaca");
  if(crem && requierePlaca) requierePlaca.checked=true;
  const tieneExequia=exequia.checked&&!sinVelacion;

  // En domicilio la velación conserva fechas y exequia, pero no usa sala
  // ni tiempo de capillas. Los servicios dentro de capillas no cambian.
  ["wrapInicio","wrapTermino","wrapExequiaToggle"].forEach(id=>toggle(id,!sinVelacion));
  toggle("wrapSala",!sinVelacion&&!domicilio);
  toggle("wrapTiempo",!sinVelacion&&!domicilio);
  toggle("domicilioNota",domicilio);
  toggle("wrapExequia",tieneExequia);
  setRequired("sala",!sinVelacion&&!domicilio);
  setRequired("inicio",!sinVelacion);
  setRequired("termino",!sinVelacion);
  setRequired("tiempoCapillas",!sinVelacion&&!domicilio);
  setRequired("horaExequia",tieneExequia);

  toggle("wrapTipoAtaud",!renta);
  setRequired("tipoAtaud",!renta);

  toggle("crematorioSection",crem);
  setRequired("referenciaCrematorio",crem);
  // El horario lo determina Crematorio; Capillas puede registrar sin fecha ni hora.
  setRequired("inicioCrematorio",false);
  setRequired("personalCrematorio",crem);

  toggle("inhumacionSection",svc==="Inhumación");

  const viEligible=prevision?.value==="Previsión" && ["Inhumación","Cremación"].includes(svc);
  toggle("wrapPrevisionViCremacion",viEligible);
  if(!viEligible && previsionViOpcionCremacion)previsionViOpcionCremacion.checked=false;

  const cod=(viEligible && previsionViOpcionCremacion?.checked===true)
    ? "VI"
    : (CODIGO_SERVICIO[svc]||"");
  const ata=renta?"":(CODIGO_ATAUD[tipoAtaud.value]||"");
  document.getElementById("codigoServicio").textContent=cod||"—";
  document.getElementById("codigoAtaud").textContent=ata||"—";
  const num=numeroServicio.value.trim();
  let ref="—";
  if(cod&&num){
    ref=renta ? (cod+" - "+num) : (ata ? (cod+" - "+ata+" - "+num) : (cod+" - "+num));
  }
  document.getElementById("referenciaPreview").textContent=ref;
}
function updateExtras(){
  const selected=selectedExtras();
  document.querySelectorAll(".extra-item").forEach(el=>{
    el.classList.toggle("active",selected.includes(el.dataset.extra));
  });
  updateTotal();
}
function updateTotal(){
  let total=parseFloat(precioVenta.value||"0")||0;
  selectedExtras().forEach(name=>{
    const input=document.querySelector('[data-extra-input="'+name.replace(/"/g,'\\"')+'"]');
    if(input) total+=parseFloat(input.value||"0")||0;
  });
  document.getElementById("ventaTotal").textContent=total.toLocaleString("en-US",{style:"currency",currency:"USD"});
}

servicio.addEventListener("change",updateRules);
ubicacionServicio?.addEventListener("change",updateRules);
prevision?.addEventListener("change",updateRules);
previsionViOpcionCremacion?.addEventListener("change",updateRules);
exequia.addEventListener("change",updateRules);
tipoAtaud.addEventListener("change",updateRules);
numeroServicio.addEventListener("input",updateRules);
document.getElementById("fechaNacimiento").addEventListener("change",calcAge);
document.getElementById("fechaDefuncion").addEventListener("change",calcAge);
extrasSelect.addEventListener("change",updateExtras);
precioVenta.addEventListener("input",updateTotal);
extrasMontos.addEventListener("input",updateTotal);
document.getElementById("resetBtn").addEventListener("click",()=>{
  form.reset();
  document.querySelectorAll(".extra-item input").forEach(i=>i.value="");
  calcAge();
  updateRules();
  updateExtras();
});
form.addEventListener("keydown",e=>{
  if(e.key!=="Enter")return;
  const target=e.target;
  if(target instanceof HTMLTextAreaElement)return;
  if(target instanceof HTMLButtonElement)return;
  // Evita que Enter en un campo dispare el submit nativo del formulario.
  e.preventDefault();
});

updateRules();
updateExtras();


/* Navegación visual tipo Solicitud de Venta. No modifica la lógica de negocio. */
let currentWizardStep=0;
function wizardPanels(){return Array.from(document.querySelectorAll(".wizard-panel"));}
function showWizardStep(step){
  const panels=wizardPanels();
  const max=panels.length-1;
  currentWizardStep=Math.max(0,Math.min(step,max));
  panels.forEach((panel,index)=>panel.classList.toggle("active",index===currentWizardStep));
  document.querySelectorAll(".wizard-step").forEach((button,index)=>{
    button.classList.toggle("active",index===currentWizardStep);
    button.classList.toggle("completed",index<currentWizardStep);
  });
  document.getElementById("currentStepNumber").textContent=String(currentWizardStep+1);
  document.getElementById("prevStep").style.visibility=currentWizardStep===0?"hidden":"visible";
  document.getElementById("nextStep").classList.toggle("hidden",currentWizardStep===max);
  document.getElementById("submitBtn").classList.toggle("hidden",currentWizardStep!==max);
  window.scrollTo({top:0,behavior:"smooth"});
}
function validateCurrentVisualStep(){
  const panel=wizardPanels()[currentWizardStep];
  return !panel||rsUxValidate(panel,showWizardStep,wizardPanels);
}
function validateEntireForm(){
  return rsUxValidate(form,showWizardStep,wizardPanels);
}
document.getElementById("nextStep").addEventListener("click",()=>{if(validateCurrentVisualStep())showWizardStep(currentWizardStep+1);});
document.getElementById("prevStep").addEventListener("click",()=>showWizardStep(currentWizardStep-1));
document.querySelectorAll(".wizard-step").forEach(button=>{
  button.addEventListener("click",()=>{
    const target=Number(button.dataset.stepTarget||0);
    if(target<=currentWizardStep||validateCurrentVisualStep())showWizardStep(target);
  });
});
function syncOperationEmpty(){
  const crem=!document.getElementById("crematorioSection").classList.contains("hidden");
  const inh=!document.getElementById("inhumacionSection").classList.contains("hidden");
  document.getElementById("operationEmpty").classList.toggle("hidden",crem||inh);
}
servicio.addEventListener("change",syncOperationEmpty);
document.getElementById("resetBtn").addEventListener("click",()=>showWizardStep(0));
showWizardStep(0);
syncOperationEmpty();


/* Mejoras de fecha, multiselección e imagen */
function parseDisplayDate(value,withTime=true){
  if(!value)return null;
  let dt=null;

  // Native datetime-local: YYYY-MM-DDTHH:mm
  if(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(value)){
    dt=new Date(value);
    return Number.isNaN(dt.getTime())?null:dt;
  }

  // Native date: YYYY-MM-DD
  if(/^\d{4}-\d{2}-\d{2}$/.test(value)){
    const [y,m,d]=value.split("-").map(Number);
    dt=new Date(y,m-1,d,0,0,0,0);
    return Number.isNaN(dt.getTime())?null:dt;
  }

  // Legacy display fallback: dd/mm/yyyy HH:mm
  const parts=value.trim().split(" ");
  const d=parts[0].split("/");
  if(d.length!==3)return null;
  const day=Number(d[0]),month=Number(d[1])-1,year=Number(d[2]);
  let hour=0,minute=0;
  if(withTime&&parts[1]){
    const t=parts[1].split(":");
    hour=Number(t[0]||0);minute=Number(t[1]||0);
  }
  dt=new Date(year,month,day,hour,minute,0,0);
  return Number.isNaN(dt.getTime())?null:dt;
}

/* Selectores nativos date/datetime-local. */

calcAge=function(){
  const n=document.getElementById("fechaNacimiento").value;
  const d=document.getElementById("fechaDefuncion").value;
  const out=document.getElementById("edad");
  const birth=parseDisplayDate(n,false);
  const death=parseDisplayDate(d,true);
  if(!birth||!death){out.value="";return;}
  let age=death.getFullYear()-birth.getFullYear();
  const birthday=new Date(death.getFullYear(),birth.getMonth(),birth.getDate());
  if(birthday>death)age--;
  out.value=Math.max(0,age);
};
document.getElementById("fechaNacimiento").addEventListener("input",calcAge);
document.getElementById("fechaDefuncion").addEventListener("input",calcAge);

/* Dropdown multiselección */
const extrasMenu=document.getElementById("extrasMenu");
const extrasDropdown=document.getElementById("extrasDropdown");
const extrasToggle=document.getElementById("extrasToggle");
const extrasToggleText=document.getElementById("extrasToggleText");

function updateExtrasToggleLabel(){
  const selected=selectedExtras();
  if(!extrasToggleText)return;
  if(selected.length===0){
    extrasToggleText.textContent="Seleccionar servicios";
  }else if(selected.length===1){
    extrasToggleText.textContent=selected[0];
  }else{
    extrasToggleText.textContent=selected.length+" servicios seleccionados";
  }
}

function setExtrasDropdownOpen(open){
  if(!extrasMenu||!extrasToggle)return;
  extrasMenu.classList.toggle("hidden",!open);
  extrasToggle.setAttribute("aria-expanded",open?"true":"false");
  extrasDropdown?.classList.toggle("open",open);
}

extrasToggle?.addEventListener("click",e=>{
  e.preventDefault();
  e.stopPropagation();
  setExtrasDropdownOpen(extrasMenu.classList.contains("hidden"));
});

document.addEventListener("click",e=>{
  if(!extrasDropdown?.contains(e.target)) setExtrasDropdownOpen(false);
});

extrasMenu?.addEventListener("click",e=>e.stopPropagation());

function syncExtrasNativeFromChecks(){
  const checked=Array.from(extrasMenu.querySelectorAll('input[type="checkbox"]:checked')).map(i=>i.value);
  Array.from(extrasSelect.options).forEach(o=>o.selected=checked.includes(o.value));
  if(checked.includes("No Aplica")){
    Array.from(extrasMenu.querySelectorAll('input[type="checkbox"]')).forEach(i=>{
      if(i.value!=="No Aplica")i.checked=false;
    });
    Array.from(extrasSelect.options).forEach(o=>o.selected=o.value==="No Aplica");
  }
  const finalSelected=selectedExtras();
  updateExtras();
  updateExtrasToggleLabel();
}

EXTRAS.forEach(name=>{
  const label=document.createElement("label");
  label.className="multi-option";
  const check=document.createElement("input");
  check.type="checkbox";
  check.value=name;
  const text=document.createElement("span");
  text.textContent=name;
  label.append(check,text);
  extrasMenu.appendChild(label);
  check.addEventListener("change",()=>{
    if(name==="No Aplica"&&check.checked){
      extrasMenu.querySelectorAll('input[type="checkbox"]').forEach(i=>{if(i!==check)i.checked=false;});
    }else if(name!=="No Aplica"&&check.checked){
      const na=extrasMenu.querySelector('input[value="No Aplica"]');
      if(na)na.checked=false;
    }
    syncExtrasNativeFromChecks();
  });
});


/* Editor de esquela */
let cropper=null;
const esquelaInput=document.getElementById("esquelaInput");
const imageEditor=document.getElementById("imageEditor");
const cropImage=document.getElementById("cropImage");
const imageResult=document.getElementById("imageResult");
const croppedPreview=document.getElementById("croppedPreview");
const processedInput=document.getElementById("esquelaProcesada");

function openCropperFromFile(file){
  if(!file)return;
  const reader=new FileReader();
  reader.onload=()=>{
    cropImage.src=reader.result;
    imageEditor.classList.remove("hidden");
    imageResult.classList.add("hidden");
    if(cropper){cropper.destroy();cropper=null;}
    cropImage.onload=()=>{
      cropper=new Cropper(cropImage,{
        aspectRatio:1,
        viewMode:1,
        dragMode:"move",
        autoCropArea:.82,
        background:false,
        responsive:true,
        restore:false,
        guides:true,
        center:true,
        movable:true,
        zoomable:true,
        rotatable:true,
        scalable:false
      });
    };
  };
  reader.readAsDataURL(file);
}
esquelaInput.addEventListener("change",()=>openCropperFromFile(esquelaInput.files[0]));
document.getElementById("zoomOutBtn").addEventListener("click",()=>cropper&&cropper.zoom(-.1));
document.getElementById("zoomInBtn").addEventListener("click",()=>cropper&&cropper.zoom(.1));
document.getElementById("rotateBtn").addEventListener("click",()=>cropper&&cropper.rotate(90));
document.getElementById("resetCropBtn").addEventListener("click",()=>cropper&&cropper.reset());
document.getElementById("applyCropBtn").addEventListener("click",()=>{
  if(!cropper)return;
  const canvas=cropper.getCroppedCanvas({width:800,height:800,imageSmoothingEnabled:true,imageSmoothingQuality:"high"});
  const data=canvas.toDataURL("image/jpeg",.9);
  processedInput.value=data;
  croppedPreview.src=data;
  imageEditor.classList.add("hidden");
  imageResult.classList.remove("hidden");
});
document.getElementById("editCropBtn").addEventListener("click",()=>{
  imageResult.classList.add("hidden");
  imageEditor.classList.remove("hidden");
});

document.getElementById("resetBtn").addEventListener("click",()=>{
  extrasMenu.querySelectorAll('input[type="checkbox"]').forEach(i=>i.checked=false);
  updateExtrasToggleLabel();
  setExtrasDropdownOpen(false);

  if(cropper){cropper.destroy();cropper=null;}
  imageEditor.classList.add("hidden");
  imageResult.classList.add("hidden");
  processedInput.value="";
  croppedPreview.removeAttribute("src");
});


/* Mostrar nombre de documentos seleccionados */
[
  ["certificadoDefuncion","certificadoDefuncionName"],
  ["ordenInhumacionCremacion","ordenInhumacionCremacionName"]
].forEach(([inputId,labelId])=>{
  const input=document.getElementById(inputId);
  const label=document.getElementById(labelId);
  if(input&&label){
    input.addEventListener("change",()=>{
      const file=input.files&&input.files[0];
      label.textContent=file?file.name:"PDF o imagen";
    });
  }
});




/* Fecha + hora separadas visualmente, un solo valor combinado para SharePoint */
function jdjpPad2(n){ return String(n).padStart(2,"0"); }

function jdjpDateToIso(dateText,timeText){
  if(!dateText || !timeText) return "";
  const p=dateText.split("/");
  if(p.length!==3) return "";
  const [dd,mm,yyyy]=p;
  if(!/^\d{2}$/.test(dd) || !/^\d{2}$/.test(mm) || !/^\d{4}$/.test(yyyy)) return "";
  if(!/^\d{2}:\d{2}$/.test(timeText)) return "";
  return yyyy+"-"+mm+"-"+dd+"T"+timeText+":00";
}

function jdjpIsoToParts(value){
  if(!value) return {date:"",time:""};
  // ISO/local SharePoint-style value
  let m=value.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
  if(m) return {date:m[3]+"/"+m[2]+"/"+m[1],time:m[4]+":"+m[5]};
  // Legacy display value
  m=value.match(/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}):(\d{2})/);
  if(m) return {date:m[1]+"/"+m[2]+"/"+m[3],time:m[4]+":"+m[5]};
  return {date:"",time:""};
}

function formatJdjpDateOnly(raw){
  const digits=String(raw||"").replace(/\D/g,"").slice(0,8);
  if(digits.length<=2) return digits;
  if(digits.length<=4) return digits.slice(0,2)+"/"+digits.slice(2);
  return digits.slice(0,2)+"/"+digits.slice(2,4)+"/"+digits.slice(4);
}

function applyJdjpDateOnlyMask(el){
  if(!el || el.dataset.jdjpMask==="1") return;
  el.dataset.jdjpMask="1";
  el.addEventListener("input",()=>{
    const formatted=formatJdjpDateOnly(el.value);
    if(el.value!==formatted) el.value=formatted;
  });
}

function syncJdjpCombined(original,dateInput,timeInput){
  original.value=jdjpDateToIso(dateInput.value,timeInput.value);
  original.dispatchEvent(new Event("input",{bubbles:true}));
  original.dispatchEvent(new Event("change",{bubbles:true}));
}

function createJdjpSplitDateTime(original){
  if(!original || original.dataset.jdjpSplit==="1") return;
  original.dataset.jdjpSplit="1";

  const existing=jdjpIsoToParts(original.value);
  const wasRequired=original.required;
  original.required=false;
  original.type="hidden";
  original.classList.remove("datetime-picker");

  const wrap=document.createElement("div");
  wrap.className="split-datetime";

  const dateWrap=document.createElement("div");
  dateWrap.className="split-datetime-part split-date-part";
  const dateLabel=document.createElement("span");
  dateLabel.className="split-datetime-label";
  dateLabel.textContent="Fecha";
  const dateInput=document.createElement("input");
  dateInput.type="text";
  dateInput.className="split-date-input";
  dateInput.placeholder="dd/mm/yyyy";
  dateInput.autocomplete="off";
  dateInput.value=existing.date;

  const timeWrap=document.createElement("div");
  timeWrap.className="split-datetime-part split-time-part";
  const timeLabel=document.createElement("span");
  timeLabel.className="split-datetime-label";
  timeLabel.textContent="Hora";
  const timeInput=document.createElement("input");
  timeInput.type="time";
  timeInput.className="split-time-input";
  timeInput.step="60";
  timeInput.value=existing.time;

  dateWrap.append(dateLabel,dateInput);
  timeWrap.append(timeLabel,timeInput);
  wrap.append(dateWrap,timeWrap);
  original.after(wrap);

  original.dataset.dateInputId=original.id+"__date";
  original.dataset.timeInputId=original.id+"__time";
  dateInput.id=original.dataset.dateInputId;
  timeInput.id=original.dataset.timeInputId;

  if(wasRequired){
    dateInput.required=true;
    timeInput.required=true;
  }

  applyJdjpDateOnlyMask(dateInput);

  if(window.flatpickr){
    flatpickr(dateInput,{
      enableTime:false,
      dateFormat:"d/m/Y",
      allowInput:true,
      disableMobile:true,
      locale:"es",
      onChange:()=>{
        syncJdjpCombined(original,dateInput,timeInput);
        if(original.id==="fechaDefuncion") calcAge();
      }
    });
  }

  const sync=()=>{
    syncJdjpCombined(original,dateInput,timeInput);
    if(original.id==="fechaDefuncion") calcAge();
  };
  dateInput.addEventListener("input",sync);
  dateInput.addEventListener("change",sync);
  timeInput.addEventListener("input",sync);
  timeInput.addEventListener("change",sync);
}

function initJdjpDatePickers(){
  if(window.flatpickr && flatpickr.l10ns && flatpickr.l10ns.es){
    flatpickr.localize(flatpickr.l10ns.es);
  }

  document.querySelectorAll(".datetime-picker").forEach(createJdjpSplitDateTime);

  document.querySelectorAll(".date-only-picker").forEach(el=>{
    applyJdjpDateOnlyMask(el);
    if(window.flatpickr){
      if(el._flatpickr) el._flatpickr.destroy();
      flatpickr(el,{
        enableTime:false,
        dateFormat:"d/m/Y",
        allowInput:true,
        disableMobile:true,
        locale:"es",
        onChange:()=>{ if(el.id==="fechaNacimiento") calcAge(); }
      });
    }
  });
}
initJdjpDatePickers();

/* Hacer que Required se aplique a las dos partes visibles */
const jdjpOriginalSetRequired=setRequired;
setRequired=function(id,on){
  const el=document.getElementById(id);
  if(!el) return;

  if(el.dataset.jdjpSplit==="1"){
    const d=document.getElementById(el.dataset.dateInputId);
    const t=document.getElementById(el.dataset.timeInputId);
    if(d) d.required=!!on;
    if(t) t.required=!!on;
    el.required=false;
    return;
  }

  jdjpOriginalSetRequired(id,on);
};

/* Reaplicar reglas una vez creados los controles separados */
updateRules();



function rsSyncTestModeUi(){
  const toggle=document.getElementById("modoPrueba");
  const pill=document.getElementById("modePill");
  const help=document.getElementById("testModeHelp");
  if(!toggle)return;
  const active=toggle.checked===true;
  if(pill) pill.textContent=active?"Prueba · conectado a SharePoint":"Producción · conectado a SharePoint";
  if(help) help.hidden=!active;
}
document.getElementById("modoPrueba")?.addEventListener("change",rsSyncTestModeUi);
rsSyncTestModeUi();

/* Integración SharePoint: Eventos Capillas */
function rsMoneyNumber(text){
  const n=Number(String(text||"").replace(/[^0-9.-]/g,""));
  return Number.isFinite(n)?n:0;
}

function rsPayload(){
  const data=new FormData(form);
  const servicioActual=String(data.get("servicio")||"").trim();
  const sinVelacion=servicioActual==="Cremación Directa (sin velación)";
  const domicilio=String(data.get("ubicacion")||"").trim()==="Domicilio";
  const servicioCremacion=["Cremación","Cremación Directa (con velación)","Cremación Directa (sin velación)"].includes(servicioActual);
  const extrasSeleccionados=selectedExtras();
  // SharePoint tiene "Servicios Extra" como obligatorio.
  // Si el usuario no selecciona adicionales, registrar explicitamente "No Aplica".
  const extras=extrasSeleccionados.length?extrasSeleccionados:["No Aplica"];
  const extraAmounts={};
  document.querySelectorAll("[data-extra-input]").forEach(input=>{
    const key=input.dataset.extraInput;
    if(key) extraAmounts[key]=input.value===""?null:Number(input.value);
  });
  return {
    numeroReferencia:String(data.get("numeroReferencia")||"").trim(),
    servicio:servicioActual,
    ubicacion:String(data.get("ubicacion")||"").trim(),
    // Cremacion directa sin velacion no usa datos de capilla ni crea evento de velacion.
    sala:(sinVelacion||domicilio)?"":String(data.get("sala")||"").trim(),
    inicio:sinVelacion?"":String(document.getElementById("inicio")?.value||""),
    termino:sinVelacion?"":String(document.getElementById("termino")?.value||""),
    llevaExequia:sinVelacion?false:document.getElementById("llevaExequia")?.checked===true,
    tiempoCapillas:(sinVelacion||domicilio)?"":String(data.get("tiempoCapillas")||"").trim(),
    horaExequia:sinVelacion?"":String(document.getElementById("horaExequia")?.value||""),
    prevision:String(data.get("prevision")||"").trim(),
    previsionViOpcionCremacion:previsionViOpcionCremacion?.checked===true,
    tipoAtaud:String(data.get("tipoAtaud")||"").trim(),
    numeroServicio:String(data.get("numeroServicio")||"").trim(),
    codigoServicio:String(document.getElementById("codigoServicio")?.textContent||"").replace("—","").trim(),
    codigoAtaud:String(document.getElementById("codigoAtaud")?.textContent||"").replace("—","").trim(),
    referencia:String(document.getElementById("referenciaPreview")?.textContent||"").replace("—","").trim(),
    requierePlaca:servicioCremacion || document.getElementById("requierePlaca")?.checked===true,
    titular:String(data.get("titular")||"").trim(),
    prefijo:String(data.get("prefijo")||"").trim(),
    fallecido:String(data.get("fallecido")||"").trim(),
    fechaNacimiento:String(document.getElementById("fechaNacimiento")?.value||""),
    fechaDefuncion:String(document.getElementById("fechaDefuncion")?.value||""),
    sexo:String(data.get("sexo")||"").trim(),
    edad:String(document.getElementById("edad")?.value||""),
    destinoFinal:String(data.get("destinoFinal")||"").trim(),
    embalsamador:String(data.get("embalsamador")||"").trim(),
    rescate1:String(data.get("rescate1")||"").trim(),
    rescate2:String(data.get("rescate2")||"").trim(),
    ubicacionRescate:String(data.get("ubicacionRescate")||"").trim(),
    motivo:String(data.get("motivo")||"").trim(),
    referenciaCrematorio:String(data.get("referenciaCrematorio")||"").trim(),
    inicioCrematorio:String(document.getElementById("inicioCrematorio")?.value||""),
    personalCrematorio:String(data.get("personalCrematorio")||"").trim(),
    fechaHoraInhumacion:String(document.getElementById("fechaHoraInhumacion")?.value||""),
    fechaCompra:String(document.getElementById("fechaCompra")?.value||""),
    personalVenta:String(data.get("personalVenta")||"").trim(),
    precioVenta:data.get("precioVenta")===""?null:Number(data.get("precioVenta")),
    serviciosExtra:extras,
    extraAmounts,
    ventaTotal:rsMoneyNumber(document.getElementById("ventaTotal")?.textContent||"0"),
    modoPrueba:document.getElementById("modoPrueba")?.checked===true
  };
}


function rsTellMeByeUrl(fullName){
  let name=String(fullName||"").trim().replace(/\s+/g," ");
  name=name.normalize("NFD").replace(/[\u0300-\u036f]/g,"");
  name=name.toUpperCase().replace(/[^A-Z0-9 ]+/g,"").trim().replace(/\s+/g,"-");
  return "https://tellmebye.com/"+encodeURIComponent(name)+"&accessbycode=1";
}

async function rsQrFileForEsquela(){
  const fallecido=String(form.elements.namedItem("fallecido")?.value||"").trim();
  if(!fallecido) throw new Error("Falta el nombre del fallecido para generar el QR.");
  if(typeof window.QRCode!=="function"){
    throw new Error("No fue posible cargar el generador de QR. Recarga la pagina e intenta de nuevo.");
  }

  const url=rsTellMeByeUrl(fallecido);
  const holder=document.createElement("div");
  holder.style.position="fixed";
  holder.style.left="-10000px";
  holder.style.top="-10000px";
  document.body.appendChild(holder);

  try{
    new window.QRCode(holder,{
      text:url,
      width:420,
      height:420,
      colorDark:"#111111",
      colorLight:"#FFFFFF",
      correctLevel:window.QRCode.CorrectLevel.M
    });

    // qrcodejs genera un canvas en el mismo ciclo, pero cedemos un frame
    // para asegurar que el dibujo ya este listo antes de serializarlo.
    await new Promise(resolve=>requestAnimationFrame(()=>resolve()));
    const canvas=holder.querySelector("canvas");
    if(!canvas) throw new Error("El generador QR no produjo una imagen.");

    const blob=await new Promise((resolve,reject)=>{
      canvas.toBlob(value=>value?resolve(value):reject(new Error("No fue posible convertir el QR a PNG.")),"image/png");
    });

    return {
      url,
      file:new File([blob],"QR_Esquela.png",{type:"image/png"})
    };
  }finally{
    holder.remove();
  }
}

async function rsCroppedFile(){
  const value=String(document.getElementById("esquelaProcesada")?.value||"");

  // 1) Si el usuario ya aplico el recorte, usar exactamente esa imagen.
  if(value.startsWith("data:image/")){
    const response=await fetch(value);
    const blob=await response.blob();
    return new File([blob],"Imagen_Esquela.jpg",{type:blob.type||"image/jpeg"});
  }

  // 2) Si selecciono una foto pero no presiono "Aplicar", tomar el recorte
  // actual del editor automaticamente al publicar/guardar borrador.
  if(cropper){
    const canvas=cropper.getCroppedCanvas({
      width:800,
      height:800,
      imageSmoothingEnabled:true,
      imageSmoothingQuality:"high"
    });
    if(canvas){
      const blob=await new Promise((resolve,reject)=>{
        canvas.toBlob(
          value=>value?resolve(value):reject(new Error("No fue posible preparar la foto de la esquela.")),
          "image/jpeg",
          .9
        );
      });
      return new File([blob],"Imagen_Esquela.jpg",{type:"image/jpeg"});
    }
  }

  // 3) Ultimo respaldo: si existe un archivo seleccionado pero Cropper no
  // alcanzo a inicializar, enviar el archivo original. El servidor aplicara
  // el recorte circular centrado al componer la esquela.
  const original=esquelaInput?.files?.[0];
  if(original){
    return new File([original],"Imagen_Esquela"+(original.name.match(/\.[A-Za-z0-9]+$/)?.[0]||".jpg"),{
      type:original.type||"image/jpeg"
    });
  }

  return null;
}

async function rsSubmitToSharePoint(){
  const button=document.getElementById("submitBtn");
  const status=document.getElementById("status");
  if(!button||button.disabled||rsUxPublished)return;

  const original=button.textContent;
  button.disabled=true;
  button.textContent="Registrando...";
  if(status) status.textContent="Enviando información a SharePoint...";

  try{
    const body=new FormData();
    const payload=rsPayload();
    body.append("submissionIntent","final");
    body.append("payload",JSON.stringify(payload));
    const draftId=document.getElementById("draftId")?.value||"";
    if(draftId) body.append("draftId",draftId);
    const editItemId=document.getElementById("editItemId")?.value||"";
    if(editItemId) body.append("editItemId",editItemId);

    const cropped=await rsCroppedFile();
    if(cropped) body.append("esquelaProcesadaFile",cropped,cropped.name);

    if(status) status.textContent="Generando codigo QR de la esquela...";
    const qr=await rsQrFileForEsquela();
    body.append("qrEsquelaFile",qr.file,qr.file.name);

    const cert=document.getElementById("certificadoDefuncion")?.files?.[0];
    if(cert) body.append("certificadoDefuncion",cert,cert.name);

    const orden=document.getElementById("ordenInhumacionCremacion")?.files?.[0];
    if(orden) body.append("ordenInhumacionCremacion",orden,orden.name);

    const response=await fetch("api/registro-servicio.php",{
      method:"POST",
      body,
      credentials:"same-origin",
      headers:{"Accept":"application/json"}
    });
    const result=await response.json().catch(()=>null);
    if(!response.ok || !result?.ok){
      throw new Error(result?.message||("HTTP "+response.status));
    }

    rsUxPublished=true;
    console.log("Resultado completo Registro Servicios:",result);

    const plate=result?.plate||null;
    const plateEmail=result?.plateEmail||null;
    const letter=result?.letter||null;
    const email=result?.email||null;
    const esquela=result?.esquela||null;
    const tellmebye=result?.tellmebye||null;
    const calendar=result?.calendar||null;

    const lines=[
      result.modified===true
        ? "Servicio modificado correctamente en SharePoint."
        : "Servicio registrado correctamente en SharePoint.",
      "ID: "+result.itemId
    ];

    if(plate?.required===true){
      if(plate?.savedToSharePoint===true){
        lines.push("Placa: OK - "+(plate.fileName||"PNG"));
      }else{
        lines.push("Placa: ERROR"+(plate?.error?(" - "+plate.error):""));
      }
    }else{
      lines.push("Placa: no requerida");
    }

    if(plateEmail?.sent===true){
      lines.push("Correo de placa: ENVIADO");
    }else if(plateEmail?.enabled===true){
      lines.push("Correo de placa: ERROR"+(plateEmail?.error?(" - "+plateEmail.error):""));
    }

    if(letter?.required===true){
      if(letter?.attachedToSharePoint===true || letter?.created===true){
        lines.push("Carta: OK"+(letter?.fileName?(" - "+letter.fileName):""));
      }else{
        lines.push("Carta: ERROR"+(letter?.error?(" - "+letter.error):""));
      }
    }

    if(calendar?.skipped===true){
      lines.push("Calendario: "+(calendar?.reason||"OMITIDO"));
    }else if(calendar?.created===true){
      lines.push("Calendario: CREADO");
    }else if(calendar?.enabled===false){
      lines.push("Calendario: deshabilitado");
    }else if(calendar?.enabled===true){
      lines.push("Calendario: ERROR"+(calendar?.error?(" - "+calendar.error):""));
    }

    if(email?.sent===true){
      lines.push("Correo: ENVIADO");
      if(Array.isArray(email?.recipients) && email.recipients.length){
        lines.push("Destinatarios: "+email.recipients.join(", "));
      }
      if(Array.isArray(email?.attachmentNames) && email.attachmentNames.length){
        lines.push("Adjuntos enviados ("+email.attachmentNames.length+"): "+email.attachmentNames.join(", "));
      }
    }else if(email?.enabled===true){
      lines.push("Correo: ERROR");
      lines.push("Detalle correo: "+(email?.error||"El servidor no confirmó el envío."));
    }else{
      lines.push("Correo: no habilitado");
    }

    if(esquela?.created===true){
      lines.push("Esquela local: OK - "+(esquela.fileName||"JPG"));
      lines.push("Fondo: "+(esquela.background||"automático")+" | Tratamiento: "+(esquela.prefix||"sin prefijo"));
      if(esquela?.qrGenerated!==true){
        lines.push("QR: no se pudo descargar; se dejó marcador para revisión");
      }
    }else{
      lines.push("Esquela local: ERROR"+(esquela?.error?(" - "+esquela.error):""));
    }

    if(tellmebye?.triggered===true){
      lines.push("TellMeBye: DISPARADO ("+(tellmebye.mode||"modo no indicado")+")");
      lines.push("TellMeBye continuará actualizando el portal externo de forma independiente.");
    }else if(tellmebye?.enabled===true){
      lines.push("TellMeBye: NO DISPARADO"+(tellmebye?.error?(" - "+tellmebye.error):""));
    }else{
      lines.push("TellMeBye: no habilitado");
    }

    if(status) status.textContent=lines.join(" | ");
    button.textContent=result.modified===true?"Modificado":"Registrado";
    rsUxShowConfirmation(result,lines,"capillas");
  }catch(error){
    console.error("Registro SharePoint:",error);
    if(rsUxPublished){
      if(status)status.textContent="El registro fue confirmado por SharePoint. Consulta Mis servicios para ver el resultado.";
      return;
    }
    if(status) status.textContent="No fue posible confirmar el registro: "+(error?.message||error);
    rsUxShowRequestError(error,showWizardStep,wizardPanels);
    button.disabled=false;
    button.textContent=original;
    return;
  }
}

form.addEventListener("submit",async e=>{
  e.preventDefault();

  const submitButton=document.getElementById("submitBtn");
  if(rsUxPublished||submitButton?.disabled)return;
  const finalStep=wizardPanels().length-1;

  // Un servicio solo puede publicarse desde el ultimo paso y mediante
  // el boton explicito "Registrar servicio". Enter o cualquier submit
  // implicito durante los pasos 1-4 queda bloqueado.
  if(currentWizardStep!==finalStep || e.submitter!==submitButton){
    const status=document.getElementById("status");
    if(status)status.textContent="El servicio aun no se ha registrado. Completa los pasos y usa Registrar servicio al final.";
    return;
  }

  if(!validateEntireForm())return;
  await rsSubmitToSharePoint();
});


/* Borradores de Registro de Servicios */
function rsDraftFormData(){
  const body=new FormData();
  body.append("payload",JSON.stringify(rsPayload()));
  const current=document.getElementById("draftId")?.value||"";
  if(current) body.append("draftId",current);
  return body;
}

async function rsAddDraftFiles(body){
  const cropped=await rsCroppedFile();
  if(cropped) body.append("esquelaProcesadaFile",cropped,cropped.name);
  const cert=document.getElementById("certificadoDefuncion")?.files?.[0];
  if(cert) body.append("certificadoDefuncion",cert,cert.name);
  const orden=document.getElementById("ordenInhumacionCremacion")?.files?.[0];
  if(orden) body.append("ordenInhumacionCremacion",orden,orden.name);
}

async function rsSaveDraft(){
  if(rsUxPublished||document.getElementById("submitBtn")?.disabled)return;
  const button=document.getElementById("saveDraftBtn");
  const status=document.getElementById("status");
  if(!button)return;
  const original=button.textContent;
  button.disabled=true;
  button.textContent="Guardando...";
  try{
    const body=rsDraftFormData();
    await rsAddDraftFiles(body);
    const response=await fetch("api/guardar-borrador.php",{method:"POST",body,credentials:"same-origin",headers:{"Accept":"application/json"}});
    const result=await response.json().catch(()=>null);
    if(!response.ok||!result?.ok) throw new Error(result?.message||("HTTP "+response.status));
    document.getElementById("draftId").value=result.draftId||"";
    const url=new URL(location.href);
    url.searchParams.set("draft",result.draftId);
    url.searchParams.delete("nuevo");
    history.replaceState(null,"",url);
    if(status) status.textContent="Borrador guardado. Puedes continuar después desde Mis servicios.";
    button.textContent="Borrador guardado";
    setTimeout(()=>{button.textContent=original;button.disabled=false;},1500);
  }catch(error){
    console.error("Guardar borrador:",error);
    if(status) status.textContent="No fue posible guardar el borrador: "+(error?.message||error);
    button.textContent=original;
    button.disabled=false;
  }
}
document.getElementById("saveDraftBtn")?.addEventListener("click",rsSaveDraft);

function rsComparable(value){
  return String(value??"").normalize("NFD").replace(/[\u0300-\u036f]/g,"").trim().toLowerCase();
}
function rsSetNamed(name,value){
  const el=form.elements.namedItem(name);
  if(!el)return;
  if(el instanceof RadioNodeList){
    el.value=value??"";
    return;
  }
  if(el.type==="checkbox"){
    el.checked=!!value;
  }else if(el instanceof HTMLSelectElement && !el.multiple){
    const wanted=rsComparable(value);
    const match=Array.from(el.options).find(o=>rsComparable(o.value)===wanted || rsComparable(o.textContent)===wanted);
    el.value=match?match.value:(value??"");
    el.dispatchEvent(new Event("change",{bubbles:true}));
  }else{
    el.value=value??"";
    el.dispatchEvent(new Event("change",{bubbles:true}));
  }
}

function rsSetDateTime(id,value){
  const original=document.getElementById(id);
  if(!original)return;
  original.value=value||"";
  if(original.dataset.jdjpSplit==="1"){
    const parts=jdjpIsoToParts(value||"");
    const d=document.getElementById(original.dataset.dateInputId);
    const t=document.getElementById(original.dataset.timeInputId);
    if(d)d.value=parts.date;
    if(t)t.value=parts.time;
  }
}

function rsApplyDraftPayload(p){
  if(!p||typeof p!=="object")return;
  const simple=["numeroReferencia","servicio","ubicacion","sala","tiempoCapillas","prevision","tipoAtaud","numeroServicio","titular","prefijo","fallecido","sexo","destinoFinal","embalsamador","rescate1","rescate2","ubicacionRescate","motivo","referenciaCrematorio","personalCrematorio","personalVenta","precioVenta"];
  simple.forEach(k=>rsSetNamed(k,p[k]??""));
  document.getElementById("llevaExequia").checked=!!p.llevaExequia;
  document.getElementById("requierePlaca").checked=!!p.requierePlaca;
  if(previsionViOpcionCremacion)previsionViOpcionCremacion.checked=!!p.previsionViOpcionCremacion;

  ["inicio","termino","horaExequia","fechaDefuncion","inicioCrematorio","fechaHoraInhumacion"].forEach(k=>rsSetDateTime(k,p[k]||""));
  const nacimiento=document.getElementById("fechaNacimiento");
  if(nacimiento)nacimiento.value=p.fechaNacimiento||"";
  const compra=document.getElementById("fechaCompra");
  if(compra)compra.value=p.fechaCompra||"";

  const selected=Array.isArray(p.serviciosExtra)?p.serviciosExtra:[];
  extrasMenu.querySelectorAll('input[type="checkbox"]').forEach(ch=>ch.checked=selected.includes(ch.value));
  Array.from(extrasSelect.options).forEach(o=>o.selected=selected.includes(o.value));
  updateExtras();
  const amounts=p.extraAmounts&&typeof p.extraAmounts==="object"?p.extraAmounts:{};
  document.querySelectorAll("[data-extra-input]").forEach(i=>{const v=amounts[i.dataset.extraInput];i.value=(v===null||v===undefined)?"":String(v);});
  updateRules();updateExtras();updateTotal();calcAge();syncOperationEmpty();
}

async function rsLoadPublishedEditFromUrl(){
  const params=new URLSearchParams(location.search);
  const id=params.get("edit");
  if(!id)return false;

  const status=document.getElementById("status");
  try{
    if(status)status.textContent="Cargando servicio publicado...";
    const response=await fetch("api/publicado-detalle.php?area=capillas&id="+encodeURIComponent(id),{
      cache:"no-store",
      credentials:"same-origin",
      headers:{"Accept":"application/json"}
    });
    const result=await response.json().catch(()=>null);
    if(!response.ok||!result?.ok)throw new Error(result?.message||("HTTP "+response.status));

    document.getElementById("editItemId").value=String(result.itemId||id);
    document.getElementById("draftId").value="";
    rsApplyDraftPayload(result.payload||{});

    const bannerTitle=document.querySelector(".form-banner h1");
    if(bannerTitle)bannerTitle.textContent="Modificar servicio";
    const bannerCopy=document.querySelector(".form-banner p");
    if(bannerCopy)bannerCopy.textContent="Actualiza la información del registro publicado. Al guardar, se modificará el mismo elemento de SharePoint.";
    const submit=document.getElementById("submitBtn");
    if(submit)submit.textContent="Guardar modificación";
    const draftButton=document.getElementById("saveDraftBtn");
    if(draftButton)draftButton.hidden=true;
    if(status)status.textContent="Servicio publicado cargado. Los cambios actualizarán el registro existente y reenviarán el correo como MODIFICADO.";
    return true;
  }catch(error){
    console.error("Cargar servicio publicado:",error);
    if(status)status.textContent="No fue posible cargar el servicio publicado: "+(error?.message||error);
    return true;
  }
}

async function rsLoadDraftFromUrl(){
  const params=new URLSearchParams(location.search);
  const id=params.get("draft");
  if(!id)return;
  const status=document.getElementById("status");
  try{
    if(status)status.textContent="Cargando borrador...";
    const response=await fetch("api/guardar-borrador.php?id="+encodeURIComponent(id),{cache:"no-store",credentials:"same-origin",headers:{"Accept":"application/json"}});
    const result=await response.json().catch(()=>null);
    if(!response.ok||!result?.ok)throw new Error(result?.message||("HTTP "+response.status));
    document.getElementById("draftId").value=id;
    rsApplyDraftPayload(result.draft?.payload||{});
    const files=result.draft?.files||{};
    if(files.certificado?.name)document.getElementById("certificadoDefuncionName").textContent=files.certificado.name+" · guardado";
    if(files.orden?.name)document.getElementById("ordenInhumacionCremacionName").textContent=files.orden.name+" · guardado";
    if(files.esquela?.name){
      const resultBox=document.getElementById("imageResult");
      if(resultBox){
        resultBox.classList.remove("hidden");
        const copy=resultBox.querySelector("span");
        if(copy)copy.textContent="La imagen ajustada ya está guardada en este borrador.";
      }
    }
    if(status)status.textContent="Borrador cargado. Continúa la captura o publícalo cuando esté completo.";
  }catch(error){
    console.error("Cargar borrador:",error);
    if(status)status.textContent="No fue posible cargar el borrador: "+(error?.message||error);
  }
}
(async()=>{
  const editing=await rsLoadPublishedEditFromUrl();
  if(!editing)await rsLoadDraftFromUrl();
})();
