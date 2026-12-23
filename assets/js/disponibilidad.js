(() => {
  "use strict";
  const el = id => document.getElementById(id);
  const value = id => el(id)?.value?.trim() || "";
  const norm = s => s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
  const date = s => {
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(s);
    return m ? m[3]+"-"+m[2]+"-"+m[1] : "";
  };
  const validDay = s => /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(Date.parse(s+"T00:00:00Z")) && new Date(s+"T00:00:00Z").toISOString().slice(0,10)===s;
  const stamp = (d,t) => validDay(d) && /^([01]\d|2[0-3]):[0-5]\d$/.test(t) ? d+"T"+t+":00" : "";
  const add = (s,mins) => new Date(Date.parse(s+"Z")+mins*60000).toISOString().slice(0,19);
  const dayShift = (s,d) => add(s+"T00:00:00", d*1440).slice(0,10);
  const timeLabel = s => s.slice(8,10)+"/"+s.slice(5,7)+" "+s.slice(11,16);
  const getSplit = id => {
    const d=date(value(id+"__date")); const t=value(id+"__time");
    if(d) return {day:d,dt:stamp(d,t)};
    const m=/^(\d{2}\/\d{2}\/\d{4}|\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/.exec(value(id));
    return m?{day:date(m[1]),dt:stamp(date(m[1]),m[2])}:{day:"",dt:""};
  };
  function node(tag,txt,cls){const n=document.createElement(tag); if(txt!==undefined)n.textContent=txt; if(cls)n.className=cls; return n;}
  function note(parent,text,kind="info"){parent.append(node("p",text,"agenda-"+kind));}
  const fmtDay=(day,opts={weekday:"short",day:"numeric",month:"short"})=>
    new Intl.DateTimeFormat("es-MX",{...opts,timeZone:"UTC"}).format(new Date(day+"T12:00:00Z"));
  const dayStart=d=>d+"T00:00:00";
  const onDay=(e,d)=>e.start<dayStart(dayShift(d,1))&&e.blockedUntil>dayStart(d);
  function btn(label,action,cls="av-btn"){
    const b=node("button",label,cls);b.type="button";b.addEventListener("click",action);return b;
  }

  const areaPalette = {
    churubusco: ["Churubusco", "#22c55e"],
    apodaca: ["Apodaca", "#f59e0b"],
    parque: ["Parque", "#3b82f6"],
    exequias: ["Exequias", "#9333ea"],
    empresarial: ["Eventos empresariales", "#475569"],
    cremacion: ["Cremación directa", "#0d9488"],
    otro: ["Otros servicios", "#64748b"]
  };

  function eventArea(e) {
    const record = String(e.record || "");
    const resource = norm(String(e.resource || ""));
    const location = norm(String(e.location || ""));

    if (record.startsWith("empresa:"))
      return "empresarial";

    if (norm(String(e.kind || "")) === "exequias")
      return "exequias";

    if (resource === "crematorio")
      return "cremacion";

    if (
      resource.startsWith("parque-") ||
      record.startsWith("parque:") ||
      location === "parque"
    ) return "parque";

    if (
      resource.startsWith("churubusco-") ||
      location.includes("churubusco")
    ) return "churubusco";

    if (
      resource.startsWith("apodaca-") ||
      location.includes("apodaca") ||
      location.includes("agua fria")
    ) return "apodaca";

    return "otro";
  }

  function legend(parent, selecting=false) {
    const line = node("div", undefined, "av-legend");

    line.append(
      node("span", "Sin bloqueo", "av-dot av-open")
    );

    if (selecting) {
      line.append(
        node("span", "Ocupado", "av-dot av-busy"),
        node("span", "Limpieza", "av-dot av-clean"),
        node("span", "Tu selección", "av-dot av-pick")
      );
    } else {
      for (const [label, color] of Object.values(areaPalette)) {
        const entry = node("span", label, "av-dot");
        entry.style.setProperty("--tone", color);
        line.append(entry);
      }

      line.append(
        node("span", "Limpieza", "av-dot av-clean")
      );
    }

    parent.append(line);
  }

  let tip,owner;
  function hideTip(){
    if(tip)tip.hidden=true;
    owner=null;
  }
  function positionTip(x,y){
    if(!tip||tip.hidden)return;
    const gap=12,w=tip.offsetWidth,h=tip.offsetHeight;
    tip.style.left=Math.max(gap,Math.min(x+gap,window.innerWidth-w-gap))+"px";
    tip.style.top=Math.max(gap,y+h+gap*2>window.innerHeight?y-h-gap:y+gap)+"px";
  }
  function bindSummary(bar,rows){
    bar.setAttribute("aria-label",rows.map(([k,v])=>k+" "+v).join(". "));
    bar.tabIndex=0;
    function show(event){
      if(!tip){
        tip=node("aside",undefined,"av-summary");
        tip.setAttribute("role","tooltip");
        document.body.append(tip);
        window.addEventListener("scroll",hideTip,true);
        window.addEventListener("resize",hideTip);
        document.addEventListener("keydown",e=>{if(e.key==="Escape")hideTip();});
        document.addEventListener("pointerdown",e=>{if(e.target!==owner)hideTip();},true);
      }
      owner=bar;
      tip.replaceChildren(node("strong",rows[0][1]));
      for(const [k,v] of rows.slice(1)){
        const row=node("div");row.append(node("span",k),node("b",v));tip.append(row);
      }
      tip.hidden=false;
      const rect=bar.getBoundingClientRect();
      positionTip(event.clientX??(rect.left+rect.width/2),event.clientY??rect.bottom);
    }
    bar.addEventListener("mouseenter",show);
    bar.addEventListener("mousemove",e=>{if(owner===bar)positionTip(e.clientX,e.clientY);});
    bar.addEventListener("focus",show);
    for(const ev of ["mouseleave","blur"])bar.addEventListener(ev,()=>{if(owner===bar)hideTip();});
  }
  function summaryRows(e,type,label,a,b,resources){
    const point =
        !e?.resource &&
        label.startsWith("Inhumación desde Capillas");
    const rows=[["Evento",label],["Recurso",resources[e?.resource]||e?.location||"Selección actual"]];
    if(e?.type&&e.type!==label)rows.push(["Servicio",e.type]);
    const start=e?.start||a,end=e?.end||b;
    rows.push(["Horario",timeLabel(start)+(point?"": " – "+timeLabel(end))]);
    if(e?.reference)rows.push(["Referencia",e.reference]);
    if(e&&e.end<e.blockedUntil)rows.push(["Limpieza",timeLabel(e.end)+" – "+timeLabel(e.blockedUntil)]);
    if(e)rows.push(["Disponibilidad",type==="info"?"Informativo · sin bloqueo":"Bloqueado hasta "+timeLabel(e.blockedUntil)]);
    return rows;
  }
  function lane(day,events,selection=null,uncertain=false,resources={},colorByArea=false){
    const t=node("span",undefined,"av-track"+(uncertain?" av-unknown":""));t.style.display="block";
    const offset=v=>Math.min(100,Math.max(0,(Date.parse(v+"Z")-Date.parse(dayStart(day)+"Z"))/864000));
    const block=(a,b,type,label,e)=>{
      const start=offset(a),end=offset(b);
      if(end<=start)return;

      const bar=node("span",end-start>15?a.slice(11,16)+"–"+b.slice(11,16):"","av-block av-"+type);
      bar.style.left=start+"%";bar.style.width=(end-start)+"%";
      if (colorByArea && e && (type === "busy" || type === "info")) {
        const area = eventArea(e);
        bar.style.setProperty("--tone", areaPalette[area][1]);

        if (area === "exequias") {
          bar.style.zIndex = "2";
          bar.style.boxShadow = "inset 0 0 0 1px #ffffff";
        }
      }
      bindSummary(bar,summaryRows(e,type,label,a,b,resources));t.append(bar);
    };
    for(const e of events){
      block(e.start,e.end,e.resource?"busy":"info",e.kind||e.type||"Servicio",e);
      if(e.end<e.blockedUntil)block(e.end,e.blockedUntil,"clean","Limpieza",e);
    }
    if(selection?.start&&selection.end>selection.start){
      block(selection.start,selection.end,"pick","Selección");
      if(selection.buffer)block(selection.end,add(selection.end,selection.buffer),"prep","Preparación prevista");
    }
    return t;
  }
  function axis(){
    const n=node("div",undefined,"av-axis");
    for(let h=0;h<=24;h+=3)n.append(node("span",String(h).padStart(2,"0")));
    return n;
  }
  function calendar(parent,data,events,from,to,key,openDay){
    const wrap=node("div",undefined,"av-calendar");
    legend(wrap);
    const days=[];
    for(let d=from;d<to;d=dayShift(d,1))days.push(d);
    const keys=key?[key]:[...Object.keys(data.resources),...(events.some(e=>!e.resource)?["info"]:[])];
    const rows=(d,k)=>events.filter(e=>(k==="info"?!e.resource:e.resource===k)&&onDay(e,d));
    if(days.length>7){
      const grid=node("div",undefined,"av-month");
      for(const name of ["Lun","Mar","Mié","Jue","Vie","Sáb","Dom"])grid.append(node("strong",name));
      for(let n=(new Date(dayStart(from)+"Z").getUTCDay()+6)%7;n>0;n--)grid.append(node("span"));
      for(const d of days){
        const cell=btn("",()=>openDay(d),"av-cell");cell.setAttribute("aria-label",fmtDay(d)+" · Ver día");
        const daily=events.filter(e=>onDay(e,d));
        cell.append(node("b",String(Number(d.slice(-2)))));
        for(const k of keys){const ev=rows(d,k);if(ev.length)cell.append(lane(d,ev,null,false,data.resources,true));}
        cell.append(node("small",daily.length?daily.length+" reg.":"—"));grid.append(cell);
      }
      wrap.append(grid);
      note(wrap,"Selecciona un día para consultar sus horarios por recurso.");
    }else{
      const grid=node("div",undefined,"av-grid");
      grid.append(node("strong","Hora local"),axis());
      for(const d of days){
        if(days.length>1)grid.append(btn(fmtDay(d),()=>openDay(d),"av-date"));
        let shown=0;
        for(const k of keys){
          const ev=rows(d,k);
          const unknown=data.issues.some(i=>!i.resource||i.resource===k);
          if(days.length>1&&!key&&!ev.length&&!unknown&&k!=="apodaca-oratorio")continue;
          grid.append(node("span",data.resources[k]||"Informativos","av-name"),lane(d,ev,null,unknown,data.resources,true));shown++;
        }
        if(!shown)grid.append(node("span","Sin eventos registrados","av-empty"));
      }
      wrap.append(grid);
    }
    parent.append(wrap);
  }
  const cursor=new Map(),mode=new Map();
  const today=()=>new Intl.DateTimeFormat("sv-SE",{timeZone:"America/Mexico_City"}).format(new Date());
  function setField(s,day,time,isEnd){
    const crem = s.target === el("checkCrematorio");
    const burial = s.target === el("checkInhumacion");

    const exequia = s.target === el("checkExequia");
    const base = exequia ? "horaExequia" : burial
        ? "fechaHoraInhumacion"
        : crem
            ? "inicioCrematorio"
            : isEnd
                ? "termino"
                : "inicio";
    const d=el(park?(isEnd?"fechaFin":"fechaInicio"):base+"__date");
    const t=el(park?(isEnd?"horaFin":"horaInicio"):base+"__time");
    if(!d||!t)return;
    const display=day.split("-").reverse().join("/");
    if(d._flatpickr)d._flatpickr.setDate(display,false,"d/m/Y");
    d.value=d.type==="date"?day:display;t.value=time;
    d.dispatchEvent(new Event("change",{bubbles:true}));t.dispatchEvent(new Event("change",{bubbles:true}));
    if(park && !isEnd){
      const end=add(stamp(day,time),60);
      const ed=el("fechaFin"), et=el("horaFin");
      if(ed && et){
        const endDay=end.slice(0,10);
        const displayEnd=endDay.split("-").reverse().join("/");
        if(ed._flatpickr)ed._flatpickr.setDate(displayEnd,false,"d/m/Y");
        ed.value=ed.type==="date"?endDay:displayEnd;
        et.value=end.slice(11,16);
        ed.dispatchEvent(new Event("change",{bubbles:true}));
        et.dispatchEvent(new Event("change",{bubbles:true}));
      }
      mode.set(s.target,"end");cursor.set(s.target,end.slice(0,10));
      return;
    }
    if(!crem && !burial && !exequia && !isEnd){
      for(const item of specs())if(item.target&&(park||item.target===s.target)){
        mode.set(item.target,"end");cursor.set(item.target,day);
      }
    }
  }
  function picker(parent,s,key,events,incomplete,resources){
    const crem = key === "crematorio";
    const burial = s.target === el("checkInhumacion");
    const exequia = s.target === el("checkExequia");
    const fixedDuration = crem ? 120 : (burial || exequia) ? 60 : 0;
    const independentPark = park;
    const box=node("div",undefined,"av-picker");
    const chosen=cursor.get(s.target)||s.startDay;
    const bar=node("div",undefined,"av-controls");

    function draw(){
      const active=cursor.get(s.target)||chosen;
      const useEnd = !fixedDuration &&
          mode.get(s.target) === "end";
      bar.replaceChildren(node("strong",fmtDay(active,{month:"long",year:"numeric"})));
      if(!fixedDuration)for(const [m,name] of [["start","Elegir inicio"],["end","Elegir término"]]){
        bar.append(btn(name,()=>{mode.set(s.target,m);cursor.set(s.target,(m==="end"?s.endDay:s.startDay)||active);refresh();},"av-btn"+((m==="end")===useEnd?" av-active":"")));
      }
      box.append(bar);
      const strip=node("div",undefined,"av-strip");
      const browse=d=>{cursor.set(s.target,d);refresh();};
      strip.append(btn("‹",()=>browse(dayShift(active,-7))));
      const monday=dayShift(active,-((new Date(dayStart(active)+"Z").getUTCDay()+6)%7));
      for(let i=0;i<7;i++){
        const d=dayShift(monday,i),b=btn("",()=>browse(d),"av-day"+(d===active?" av-active":""));
        b.append(node("small",fmtDay(d,{weekday:"short"})),node("b",d.slice(-2)));
        if(d>=s.from&&d<s.to)b.append(lane(d,events.filter(e=>onDay(e,d)),null,incomplete,resources));
        b.setAttribute("aria-label",fmtDay(d));strip.append(b);
      }
      strip.append(btn("›",()=>browse(dayShift(active,7))));box.append(strip);
      legend(box,true);
      box.append(axis(),lane(active,events.filter(e=>onDay(e,active)),s,incomplete,resources));
      const hours=node("div",undefined,"av-hours");
      const choices=node("div",undefined,"av-times");
      const start=s.start;
      for(let m=0;m<1440;m+=30){
        const at=add(dayStart(active),m),time=at.slice(11,16);
        const a=useEnd&&start?start:at;
        const z = fixedDuration
            ? add(at, fixedDuration)
            : useEnd && start
                ? add(at, s.buffer)
                : add(at, independentPark ? 60 : 1);
        const hit=events.find(e=>a<e.blockedUntil&&e.start<z);
        const invalid=useEnd&&(!start||at<=start||(park&&at<add(start,60)));
        const clean=hit&&a>=hit.end;
        const kind=invalid?"invalid":hit?(clean?"clean":"busy"):incomplete?"unknown":"open";
        const b=btn(time,()=>setField(s,active,time,useEnd),"av-slot av-"+kind+((useEnd?s.end:start)===at?" av-selected":""));
        b.disabled=!!hit||invalid||incomplete||z>dayStart(s.to);
        b.title=invalid?"Elige primero un inicio anterior":hit?(clean?"Limpieza":"Bloqueado")+" hasta "+timeLabel(hit.blockedUntil):incomplete?"Sin confirmar":time;
        choices.append(b);
      }
      hours.append(
          node(
              "small",
              exequia ? "Inicio de exequias · 1 hora" : burial
                  ? "Inicio de inhumación · 1 hora"
                  : crem
                      ? "Inicio de cremación · 2 horas"
                      : useEnd
                          ? "Término · se valida el intervalo completo"
                              + (s.buffer
                                  ? " y la hora de limpieza"
                                  : "")
                          : independentPark
                              ? "Inicio · se sugiere una hora de duración, modificable"
                              : "Inicio · selecciona una hora o escribe los minutos en el campo superior"
          ),
          choices
      );
      box.append(hours);
    }
    draw();parent.append(box);
  }
  function table(parent,events,resources){
    if(!events.length){note(parent,"Sin eventos registrados en este rango.");return;}
    const wrap=node("div",undefined,"agenda-table-wrap");
    const t=node("table",undefined,"agenda-table");const head=node("thead");const hr=node("tr");
    ["Horario","Recurso / evento","Servicio","Referencia","Bloqueo hasta"].forEach(x=>hr.append(node("th",x)));head.append(hr);t.append(head);
    const body=node("tbody");
    events.forEach(e=>{
      const row=node("tr");
      const times=timeLabel(e.start)+" – "+timeLabel(e.end);
      row.append(node("td",times),node("td",[resources[e.resource]||e.location,e.kind].filter(Boolean).join(" · ")),node("td",e.type||e.location||"—"),node("td",e.reference||"—"),
        node("td",e.resource?timeLabel(e.blockedUntil)+(e.end<e.blockedUntil?" · limpieza":""):"Informativo",e.resource?"agenda-busy":""));
      body.append(row);
    });t.append(body);wrap.append(t);parent.append(wrap);
  }

  let cached = [];

  const pendingRequests = new Map();

  let cacheGeneration = 0;

  async function load(from, to, force = false) {

    if (
      !validDay(from) ||
      !validDay(to) ||
      from >= to
    ) {
      throw new Error("Rango inválido.");
    }

    if (force) {
      cached = [];
      cacheGeneration++;
    }

    const generation = cacheGeneration;

    const hit = cached.find(c =>
      c.from <= from &&
      c.to >= to &&
      Date.now() - c.at < 60000
    );

    if (hit) {
      return hit.data;
    }

    const key = generation + "|" + from + "|" + to;

    if (pendingRequests.has(key)) {
      return pendingRequests.get(key);
    }

    const request = (async () => {

      const params = new URLSearchParams({
        from,
        to
      });

      const response = await fetch(
        "api/disponibilidad.php?" + params,
        {
          credentials: "same-origin",
          cache: "no-store"
        }
      );

      if (!response.ok) {
        throw new Error(
          response.status === 401 ||
          response.status === 403
            ? "Sesión no autorizada."
            : "No se pudo consultar SharePoint. No considerar horarios libres."
        );
      }

      const data = await response.json();

      if (
        !Array.isArray(data.events) ||
        !Array.isArray(data.issues) ||
        !data.resources
      ) {
        throw new Error("Respuesta incompleta.");
      }

      if (generation === cacheGeneration) {
        cached = [
          {
            from,
            to,
            at: Date.now(),
            data
          },
          ...cached
        ].slice(0, 4);
      }

      return data;

    })();

    pendingRequests.set(key, request);

    try {
      return await request;
    } finally {
      pendingRequests.delete(key);
    }
  }


  function warnings(parent,data,resource){
    const issues=data.issues.filter(i=>!i.resource||!resource||i.resource===resource);
    if(issues.length)note(parent,issues.length+" registro(s) con datos de disponibilidad incompletos. Revisar antes de reservar.","warn");

    return issues.length;
  }
  const agenda=el("agendaCalendar");
  if(agenda){
    function range(){
      const d=value("agendaDate"); if(!validDay(d))return null;
      const v=value("agendaView");
      if(v==="day")return [d,dayShift(d,1)];
      if(v==="week"){const weekDay=new Date(d+"T00:00:00Z").getUTCDay();const start=dayShift(d,-((weekDay+6)%7));return [start,dayShift(start,7)];}
      const start=d.slice(0,7)+"-01";const next=new Date(start+"T00:00:00Z");next.setUTCMonth(next.getUTCMonth()+1);return [start,next.toISOString().slice(0,10)];
    }
    let renderSeq=0;
    async function render(force=false){
      hideTip();
      const target=el("agendaOutput");const r=range();const ticket=++renderSeq;
      target.replaceChildren();if(!r){note(target,"Selecciona una fecha válida.","warn");return;}
      note(target,"Consultando horarios registrados…");
      try{
        const d=await load(...r,force);if(ticket!==renderSeq)return;
        target.replaceChildren(node("h2",fmtDay(r[0])+(dayShift(r[1],-1)===r[0]?"":" – "+fmtDay(dayShift(r[1],-1)))));
        warnings(target,d,value("agendaResource"));
        const key=value("agendaResource");
        const events=d.events.filter(e=>e.start<r[1]+"T00:00:00" && e.blockedUntil>r[0]+"T00:00:00" && (!key||(key==="info"?!e.resource:e.resource===key)));
        calendar(target,d,events,...r,key,day=>{el("agendaView").value="day";el("agendaDate").value=day;render();});
        target.append(node("h3","Detalle de servicios y eventos"));
        note(target,events.length+" intervalo(s) y eventos registrados · hora local Monterrey.");
        table(target,events,d.resources);
        if(d.warnings?.length){
          const diag=node("details",undefined,"av-diag");
          diag.append(node("summary","Diagnóstico · SharePoint"));
          for(const msg of d.warnings)note(diag,msg);
          target.append(diag);
        }
      }catch(e){if(e.name!=="AbortError"&&ticket===renderSeq){target.replaceChildren();note(target,e.message,"warn");}}
    }
    ["agendaDate","agendaView","agendaResource"].forEach(id=>el(id).addEventListener("change",()=>render()));
    el("agendaReload").addEventListener("click",()=>render(true));
    function move(dir){let d=value("agendaDate");if(!validDay(d))return;const v=value("agendaView");
      if(v==="month"){const dt=new Date(d.slice(0,7)+"-01T00:00:00Z");dt.setUTCMonth(dt.getUTCMonth()+dir);d=dt.toISOString().slice(0,10);}
      else d=dayShift(d,dir*(v==="week"?7:1));
      el("agendaDate").value=d;render();
    }
    el("agendaPrev").addEventListener("click",()=>move(-1));el("agendaNext").addEventListener("click",()=>move(1));
    render();return;
  }
  const form=el("capillasForm")||el("parqueForm"); if(!form)return;
  const park = !!el("parqueForm");
  if(park && el("tipoServicio") && el("servicioParque")?.closest(".form-grid")){
    const grid=el("servicioParque").closest(".form-grid"), wrap=node("div",undefined,"form-grid grid-2"), label=node("label","Servicio existente de Capillas","span-2");
    const select=node("select"), hint=node("small","Selecciona un servicio de Capillas o registra uno independiente.","hint");
    const linked=el("idServicioCapillas");
    if(!linked)throw new Error("Falta el campo de vinculación de Parque.");
    select.id="selectorServicioCapillas"; label.append(select,hint); wrap.append(label); grid.after(wrap);
    const pending=new Map(); let version=0;
    function showPrevious(){
      const id=linked.value;
      if(!id)return;
      if(!Array.from(select.options).some(o=>o.value===id))
        select.append(new Option("Servicio de Capillas #"+id+" · verificar vinculación",id));
      select.value=id;
    }
    async function reloadServices(){
      const ticket=++version, visible=norm(value("tipoServicio"))==="inhumacion";
      wrap.hidden=!visible; wrap.style.display=visible?"":"none";
      pending.clear(); select.replaceChildren(new Option("Registrar servicio independiente",""));
      if(!visible){select.disabled=false;return;}
      showPrevious(); select.disabled=true;
      hint.textContent="Consultando reservaciones…";
      try{
        const from=today(), data=await load(from,dayShift(from,32),true);
        if(ticket!==version)return;
        for(const e of data.events.filter(e=>e.resource==="parque-inhumacion"&&Number(e.idServicioCapillas)>0&&
          (e.status==="reservado" || (e.status==="confirmado" && e.record==="parque:"+value("editItemId")))).sort((a,b)=>a.start.localeCompare(b.start))){
          const id=String(e.idServicioCapillas);if(pending.has(id))continue;
          pending.set(id,e);
          const label=(e.reference||"Servicio #"+id)+" · "+timeLabel(e.start);
          const existing=Array.from(select.options).find(o=>o.value===id);
          if(existing)existing.textContent=label;else select.append(new Option(label,id));
        }
        // El borrador o detalle publicado puede terminar de cargar durante la consulta.
        showPrevious();
        hint.textContent=linked.value&&!pending.has(linked.value)
          ? "Se conserva la vinculación guardada; el servidor verificará que siga siendo válida."
          : (pending.size?"Selecciona una reservación pendiente o registra un servicio independiente.":"No hay reservaciones pendientes en los próximos 32 días.");
      }catch(e){if(ticket===version){showPrevious();hint.textContent="No fue posible consultar las reservaciones. La vinculación guardada se conserva.";}}
      finally{if(ticket===version)select.disabled=false;}
    }
    select.addEventListener("change",()=>{
      linked.value=select.value;
      const e=pending.get(select.value);
      if(select.value&&!e){refresh();return;}
      for(const [id,dt] of [["fechaInicio",e?.start],["horaInicio",e?.start],["fechaFin",e?.end],["horaFin",e?.end]]){
        const f=el(id);if(!f)continue;
        if(!dt){f._flatpickr?.clear(false);f.value="";}
        else if(id.startsWith("fecha")){const d=dt.slice(0,10);if(f._flatpickr)f._flatpickr.setDate(d,false,"Y-m-d");else f.value=d.split("-").reverse().join("/");}
        else f.value=dt.slice(11,16);
        f.dispatchEvent(new Event("change",{bubbles:true}));
      }
      const target=el("checkParqueFechas");if(target){mode.set(target,"start");if(e)cursor.set(target,e.start.slice(0,10));else cursor.delete(target);}
      refresh();
    });
    linked.addEventListener("change",()=>{showPrevious();if(!linked.value)select.value="";reloadServices();refresh();});
    el("tipoServicio").addEventListener("change",e=>{if(e.isTrusted&&norm(value("tipoServicio"))!=="inhumacion")linked.value="";reloadServices();});
    el("resetBtn")?.addEventListener("click",()=>setTimeout(reloadServices,0));
    reloadServices();
  }
  function specs(){

    if (park) {
      const startDay = date(value("fechaInicio"));
      const endDay = date(value("fechaFin"));

      const type = norm(value("tipoServicio"));
      const service = norm(value("servicioParque"));

      const target = el("checkParqueFechas");
      const duplicate = el("checkParqueTipo");

      if (duplicate) {
        duplicate.hidden = true;
        duplicate.style.display = "none";
      }

      const ready = Boolean(type && service);

      if (target) {
        target.hidden = !ready;
        target.style.display = ready ? "" : "none";
      }

      if (!ready) {
        return [];
      }

      let resource = null;

      if (type === "inhumacion") {
        resource = "parque-inhumacion";
      } else if (
        /^(deposito|resguardo)( de)? cenizas$/.test(type)
        || type === "resguardo urna"
      ) {
        resource = "parque-cenizas";
      }

      return [{
        target: target,
        startDay: startDay,
        endDay: endDay,
        start: stamp(startDay, value("horaInicio")),
        end: stamp(endDay, value("horaFin")),
        keys: resource ? [resource] : [],
        buffer: 0,
        label: "Disponibilidad Parque",
        info: !resource
          ? "Evento informativo: no tiene regla de bloqueo configurada."
          : ""
      }];
    }

    const start=getSplit("inicio"),end=getSplit("termino");
    const svc=norm(value("servicio")),loc=norm(value("ubicacion")),room=norm(value("sala")).replace(/ /g,"-");
    const direct=svc==="cremacion directa (sin velacion)";
    const key=room&&["churubusco","apodaca"].includes(loc)&&!direct?loc+"-"+room:"";
    const isCrem=svc.startsWith("cremacion");
    const burial=getSplit("fechaHoraInhumacion");
    const destination=norm(form.querySelector?.('[name="destinoFinal"]')?.value||"").replace(/\s+/g," ");
    const internalBurial=svc==="inhumacion"&&["jardines de juan pablo","inhumacion jardines de juan pablo"].includes(destination);
    const burialTarget=el("checkInhumacion");
    if(burialTarget){
      burialTarget.hidden=!internalBurial;
      burialTarget.style.display=internalBurial?"":"none";
      if(!internalBurial){
        cursor.delete(burialTarget);
        mode.delete(burialTarget);
      }
    }
    const cremTarget=el("checkCrematorio");
    if(cremTarget){
      cremTarget.hidden=!isCrem;
      cremTarget.style.display=isCrem?"":"none";
    }
    const ex=getSplit("horaExequia");
    const exTarget=el("checkExequia");
    const exActive=!direct && !!el("llevaExequia")?.checked;
    const exKey=loc==="apodaca"?"apodaca-oratorio":loc==="churubusco"?key:"";
    if(exTarget) exTarget.hidden=!exActive;
    return [
      {target:exActive?exTarget:null,startDay:ex.day,endDay:ex.dt?add(ex.dt,60).slice(0,10):ex.day,start:ex.dt,end:ex.dt?add(ex.dt,60):"",buffer:0,keys:exKey?[exKey]:[],label:"Disponibilidad de exequias",info:loc==="domicilio"?"Exequias en domicilio: sin reserva de espacio.":""},
      {target:el("checkSala"),startDay:start.day,endDay:end.day,start:start.dt,end:end.dt,buffer:60,keys:key?[key]:[],label:"Disponibilidad de sala",
       info:direct||loc==="domicilio"?"Este servicio no reserva una sala.":!["churubusco","apodaca"].includes(loc)&&loc?"Ubicación sin regla de bloqueo de sala.":""},
      {
          target: isCrem ? cremTarget : null,
          buffer: 0,
          keys: [],
          label: "Horario del crematorio",
          info: "Lo determina el personal de Crematorio. No es obligatorio ni reserva horarios desde Capillas."
      },
      {
          target: internalBurial ? burialTarget : null,
          startDay: burial.day,
          endDay: burial.dt ? add(burial.dt,60).slice(0,10) : burial.day,
          start: burial.dt,
          end: burial.dt ? add(burial.dt,60) : "",
          buffer: 0,
          keys: internalBurial ? ["parque-inhumacion"] : [],
          label: "Disponibilidad de Parque · Inhumación",
          info: ""
      }
    ];
  }
  let timer; let batch=0;
  async function refresh(force=false){
    hideTip();
    const ticket=++batch;const list=specs().filter(s=>s.target);
    const ranges=[];
    for(const s of list){
      s.target.replaceChildren(node("strong",s.label));
      if(s.info){note(s.target,s.info);continue;}
      if(!s.keys.length){note(s.target,"Selecciona la ubicación y la sala.");continue;}
      if(s.startDay&&!validDay(s.startDay)){note(s.target,"Revisa la fecha de inicio.","warn");continue;}
      const focus=cursor.get(s.target)||s.startDay||today();
      if(!s.startDay)s.startDay=focus;
      if(s.endDay && !validDay(s.endDay)){note(s.target,"Revisa la fecha de término.","warn");continue;}
      const last=s.end?add(s.end,s.buffer).slice(0,10):(s.endDay||s.startDay);
      const monday=dayShift(focus,-((new Date(dayStart(focus)+"Z").getUTCDay()+6)%7));
      const from=[s.startDay,monday].sort()[0],to=[dayShift(s.startDay,1),dayShift(last,1),dayShift(monday,8)].sort().pop();
      if(dayShift(from,32)<to){
        note(s.target,"El rango supera 32 días. Ajusta las fechas para verificarlo.","warn");
        s.target.append(btn("Volver al inicio",()=>{cursor.delete(s.target);refresh();}));continue;
      }
      ranges.push({...s,from,to,focus});
      note(s.target,"Consultando horarios bloqueados…");
    }
    if(!ranges.length)return;
    // Separate dates can be far apart; read ranges sequentially and only share cached complete responses.
    for(const s of ranges){
      if(ticket!==batch)return;
      try{
        const d=await load(s.from,s.to,force);force=false;
        if(ticket!==batch)return;
        s.target.replaceChildren(node("strong",s.label));
        for(const key of s.keys){
          s.target.append(node("h4",d.resources[key]||key));

          const events = d.events.filter(e => e.resource === key && e.start < s.to + "T00:00:00" && e.blockedUntil > s.from + "T00:00:00" && !(park && value("editItemId") && e.record === "parque:"+value("editItemId")) && !(park && key === "parque-inhumacion" && Number(value("idServicioCapillas")) > 0 && e.status === "reservado" && Number(e.idServicioCapillas) === Number(value("idServicioCapillas"))));
          const incomplete=warnings(s.target,d,key);
          if(s.start&&s.end&&s.end>s.start){
            const candidateEnd=park && s.end<add(s.start,60)?add(s.start,60):add(s.end,s.buffer);
            const conflict=events.filter(e=>s.start<e.blockedUntil&&e.start<candidateEnd);
            if(conflict.length){
              note(s.target,"HORARIO BLOQUEADO · "+conflict.length+" traslape(s) con la reserva solicitada.","error");
              const minutes=(Date.parse(candidateEnd+"Z")-Date.parse(s.start+"Z"))/60000;
              let free=s.start;
              for(const e of events){
                if(free<e.blockedUntil && e.start<add(free,minutes))free=e.blockedUntil;
              }
              if(!incomplete && add(free,minutes)<=s.to+"T00:00:00")
                note(s.target,"Siguiente opción sin traslapes registrados: "+timeLabel(free)+" – "+timeLabel(add(free,minutes-s.buffer))+(s.buffer?" · incluye limpieza posterior.":"."));
            }
            else if(incomplete)note(s.target,"DISPONIBILIDAD NO CONFIRMADA · faltan datos.","warn");
            else note(s.target,"Sin traslapes detectados en los registros consultados.","ok");
          }else if(s.start&&s.end)note(s.target,"La hora de término debe ser posterior al inicio.","warn");
          else note(s.target,"Selecciona comienzo y término para evaluar el intervalo completo.");
          const slot=node("div");
          s.target.append(slot);
          picker(slot,s,key,events,incomplete,d.resources);
          const details=node("details",undefined,"av-diag");
          const daily=events.filter(e=>onDay(e,s.focus)||e.start<(s.end?add(s.end,s.buffer):dayStart(dayShift(s.startDay,1)))&&e.blockedUntil>dayStart(s.startDay));
          details.append(node("summary","Ver horarios registrados ("+daily.length+")"));
          table(details,daily,d.resources);s.target.append(details);
        }
        const b=node("button","Actualizar disponibilidad","secondary-button");b.type="button";b.addEventListener("click",()=>refresh(true));s.target.append(b);
      }catch(e){
        if(e.name!=="AbortError"&&ticket===batch){s.target.replaceChildren(node("strong",s.label));note(s.target,e.message,"warn");}
      }
    }
  }
  function schedule(){hideTip();++batch;
    for(const s of specs())if(s.target)s.target.replaceChildren(node("strong",s.label+" · Actualizando…"));
    clearTimeout(timer);timer=setTimeout(()=>refresh(),350);}

  const relevant = e => {

      const field = e.target;
      const fieldId = field.id || "";
      const fieldName = field.name || "";

      const isDestination =
          fieldName === "destinoFinal";

      const isBurialDate =
          /^fechaHoraInhumacion(__(date|time))?$/
              .test(fieldId);

      const isRegularField =
          /^(servicio|servicioParque|ubicacion|sala|llevaExequia|horaExequia|inicio|termino|inicioCrematorio|fechaInicio|horaInicio|fechaFin|horaFin|tipoServicio)(__(date|time))?$/
              .test(fieldId);

      if (
          !isDestination &&
          !isBurialDate &&
          !isRegularField
      ) {
          return;
      }

      if (isDestination || isBurialDate) {

          const target = el("checkInhumacion");

          if (target) {

              const burial =
                  getSplit("fechaHoraInhumacion");

              if (validDay(burial.day)) {
                  cursor.set(target, burial.day);
              } else {
                  cursor.delete(target);
              }

              mode.set(target, "start");
          }

          schedule();
          return;
      }

      if (park && /^(fechaInicio|horaInicio)$/.test(fieldId) && (e.isTrusted || field._flatpickr)) {
          const start = stamp(date(value("fechaInicio")), value("horaInicio"));
          if (start && !value("fechaFin") && !value("horaFin")) {
              const end = add(start, 60), ed = el("fechaFin"), et = el("horaFin");
              if (ed && et) {
                  const day = end.slice(0,10), display = day.split("-").reverse().join("/");
                  if (ed._flatpickr) ed._flatpickr.setDate(display,false,"d/m/Y");
                  ed.value = ed.type === "date" ? day : display;
                  et.value = end.slice(11,16);
              }
          }
      }
      if (e.isTrusted || field._flatpickr) {

          for (const s of specs()) {

              if (
                  !s.target ||
                  s.target === el("checkInhumacion")
              ) {
                  continue;
              }

              const end =
                  /^(fechaFin|horaFin|termino)/
                      .test(fieldId);

              const day = end
                  ? s.endDay
                  : s.startDay;

              if (validDay(day)) {
                  cursor.set(s.target, day);
              } else {
                  cursor.delete(s.target);
              }

              if (end) {
                  mode.set(s.target, "end");
              } else if (
                  /^(inicio|fechaInicio|horaInicio)/
                      .test(fieldId)
              ) {
                  mode.set(s.target, "start");
              }
          }
      }

      schedule();
  };

  form.addEventListener("input",relevant);form.addEventListener("change",relevant);
  // flatpickr's original onChange may set the hidden field programmatically.
  form.addEventListener("click",e=>{if(e.target.closest("#resetBtn")){cursor.clear();mode.clear();schedule();}});

  refresh();
})();
