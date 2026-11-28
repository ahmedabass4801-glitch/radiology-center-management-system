var S = {tab:'day', date:null, q:'', histId:null, dDay:null};
var EX = {}, VIS = {}, BK = null;

function init(){
  api('bootstrap',{},function(b){BOOT=b;S.date=b.today;S.dDay=b.today;badge();showTab('day');startWS(refresh);});
}
function badge(){
  var b=BOOT.backup,el=$('bk');
  if(!b||!b.last_success){el.innerHTML='<span class="due">⚠ لا توجد نسخة احتياطية ناجحة</span>';return;}
  el.innerHTML='آخر نسخة احتياطية ناجحة: '+esc(b.last_success)+(b.ok?'':' <span class="due">(آخر محاولة فشلت)</span>');
}
function refresh(){
  api('bootstrap',{},function(b){
    BOOT=b;badge();if(MODAL>0)return;
    if(S.tab==='day')loadDay();
    else if(S.tab==='daily')loadDaily();
    else if(S.tab==='unpaid')loadUnpaid();
    else if(S.tab==='patients'){if(S.histId)loadHist(S.histId);else if(S.q)doSearch();}
  },function(){});
}
function showTab(t){
  S.tab=t;
  var bs=document.getElementsByTagName('button');
  for(var i=0;i<bs.length;i++)if(bs[i].getAttribute('data-act')==='tab')bs[i].className=bs[i].getAttribute('data-tab')===t?'on':'';
  var m=$('main');
  if(t==='day'){
    m.innerHTML='<div class="bar"><button data-act="dayprev">◀ اليوم السابق</button><input type="date" id="dd" value="'+S.date+'"><button data-act="daynext">اليوم التالي ▶</button><button data-act="daytoday">اليوم</button><span id="daysum" class="muted"></span></div><div id="dayList"></div>';
    $('dd').onchange=function(){if(this.value){S.date=this.value;loadDay();}};
    loadDay();
  }else if(t==='booking'){if(!BK)BK=newBK();renderBooking();}
  else if(t==='patients'){
    m.innerHTML='<div class="bar"><input id="sq" placeholder="ابحث بالاسم أو الهاتف أو ID" value="'+esc(S.q)+'" style="width:300px"><button class="pri" data-act="search">بحث</button><button data-act="newpatient">+ مريض جديد</button></div><div id="sres"></div><div id="hist"></div>';
    $('sq').onkeyup=function(e){if(e.keyCode===13){S.q=this.value;S.histId=null;doSearch();}};
    if(S.histId)loadHist(S.histId);else if(S.q)doSearch();
  }else if(t==='daily'){
    m.innerHTML='<div class="bar"><button data-act="dailyprev">◀ اليوم السابق</button><input type="date" id="dd2" value="'+S.dDay+'"><button data-act="dailynext">اليوم التالي ▶</button><button data-act="dailytoday">اليوم</button></div><div id="dres"></div>';
    $('dd2').onchange=function(){if(this.value){S.dDay=this.value;loadDaily();}};
    loadDaily();
  }else if(t==='unpaid'){m.innerHTML='<div id="ures"></div>';loadUnpaid();}
}

function isActive(s){return s==='booked'||s==='in_progress';}
function loadDay(){api('day',{date:S.date},renderDay);}
function stSelect(e,dis){
  var h='<select data-act="status" data-id="'+e.id+'"'+(dis?' disabled':'')+'>';
  for(var k in STATUS)h+='<option value="'+k+'"'+(k===e.status?' selected':'')+'>'+STATUS[k]+'</option>';
  return h+'</select>';
}
function renderDay(d){
  if(S.tab!=='day'||d.date!==S.date)return;
  EX={};VIS={};
  var h='',tot=0,paid=0,n=0;
  if(!d.visits.length)h='<div class="card muted">لا توجد حجوزات في هذا اليوم.</div>';
  for(var i=0;i<d.visits.length;i++){
    var v=d.visits[i];VIS[v.id]=v;
    if(!v.cancelled){tot+=v.total;paid+=v.paid;n++;}
    h+='<div class="card'+(v.cancelled?' cx':'')+'"><div class="ch"><div><b>'+esc(v.patient_name)+'</b> <span class="muted">#'+v.patient_id+' • '+esc(v.phone||'بدون هاتف')+(v.age!=null?' • '+v.age+' سنة':'')+'</span>'+(v.doctor?'<div class="muted">الطبيب المعالج: '+esc(v.doctor)+'</div>':'')+(v.notes?'<div class="muted">'+esc(v.notes)+'</div>':'')+'</div>';
    h+='<div>الإجمالي '+money(v.total)+' | المدفوع '+money(v.paid)+' | <b class="'+(v.remaining>0?'due':'ok')+'">المتبقي '+money(v.remaining)+'</b></div></div>';
    h+='<table><tr><th>الفحص</th><th>التخصص</th><th>السعر</th><th>المدة</th><th>الدور / الوقت المتوقع</th><th>الحالة</th><th></th></tr>';
    for(var j=0;j<v.exams.length;j++){
      var e=v.exams[j];EX[e.id]=e;
      var dis=false;
      h+='<tr><td>'+esc(e.exam_name)+(e.priority>0?' <span class="due">● عاجل</span>':'')+(e.notes?'<div class="muted">ملاحظات: '+esc(e.notes)+'</div>':'')+(e.report_doctor?'<div class="muted">طبيب التقرير: '+esc(e.report_doctor)+'</div>':'')+(e.technician?'<div class="muted">الفني: '+esc(e.technician)+'</div>':'')+'</td><td>'+esc(e.specialty_name)+'</td><td>'+money(e.price)+'</td><td>'+e.duration_min+' د</td>';
      h+='<td>'+(e.eta?('#'+e.eta.pos+' — '+(e.eta.eta_min>0?'بعد '+e.eta.eta_min+' د (≈ '+e.eta.eta_at+')':'الآن')):'')+'</td><td>'+stSelect(e,dis)+'</td>';
      h+='<td>'+(dis?'':'<button class="sm" data-act="editexam" data-id="'+e.id+'">تعديل</button>'+(isActive(e.status)?' <button class="sm" data-act="up" data-id="'+e.id+'">▲</button><button class="sm" data-act="down" data-id="'+e.id+'">▼</button>':''))+'</td></tr>';
    }
    h+='</table>';
    if(!v.cancelled)h+='<button data-act="pay" data-id="'+v.id+'">+ دفعة</button> <button data-act="move" data-id="'+v.id+'">تغيير الموعد</button> <button data-act="editvpat" data-id="'+v.id+'">تعديل بيانات المريض</button> <button data-act="hist" data-id="'+v.patient_id+'">سجل المريض</button> <button class="dng" data-act="delvisit" data-id="'+v.id+'">إلغاء الحجز</button>';
    h+='</div>';
  }
  $('dayList').innerHTML=h;
  $('dd').value=S.date;
  $('daysum').textContent='الحجوزات: '+n+' | الإجمالي '+money(tot)+' | المدفوع '+money(paid)+' | المتبقي '+money(tot-paid);
}

function newBK(){return {patient:null,exams:[blankExam()]};}
function blankExam(){return {exam_type_id:'',q:'',price:'',duration_min:''};}
function bdWarn(){var d=$('bd').value,w=$('bdw');if(!w)return;w.textContent=!d?'':(d<BOOT.today?'⚠ ده يوم فات':(d>BOOT.today?'⚠ ده يوم جاي':''));}
function renderBooking(){
  var h='<div class="card"><h3>المريض</h3>';
  if(BK.patient)h+='<div><b>'+esc(BK.patient.name)+'</b> <span class="muted">#'+BK.patient.id+' • '+esc(BK.patient.phone||'')+(BK.patient.age?' • '+esc(BK.patient.age)+' سنة':'')+'</span>'+(BK.patient.doctor?' <span class="muted">• الطبيب المعالج: '+esc(BK.patient.doctor)+'</span>':'')+' <button class="sm" data-act="clearpat">مريض جديد</button></div>';
  else h+='<input id="pn" placeholder="اسم المريض" style="width:30%"> <input id="pp" placeholder="رقم الهاتف (اختياري)" maxlength="11" style="width:20%"> <input id="pa" placeholder="السن" maxlength="3" style="width:8%"> <input id="pd" placeholder="الطبيب المعالج (اختياري)" style="width:30%">';
  h+='</div><div class="card"><h3>الحجز</h3><label>تاريخ الكشف</label><input type="date" id="bd" min="'+BOOT.today+'" value="'+BOOT.today+'"> <span id="bdw" class="due"></span><div style="margin-top:8px"><input id="brd" placeholder="طبيب التقرير (اختياري)" style="width:40%"> <input id="btc" placeholder="الفني (اختياري)" style="width:40%"></div><h3>الفحوصات</h3><div id="rows"></div><button data-act="addrow">+ إضافة فحص</button></div>';
  h+='<div class="card"><label>المبلغ المدفوع الآن</label><input type="number" id="bpaid" value="" placeholder="اكتب المبلغ" step="any"> <b id="btotal"></b><div style="margin-top:12px"><button class="pri" data-act="savebooking">حفظ الحجز</button></div></div>';
  $('main').innerHTML=h;
  $('bd').onchange=bdWarn;
  renderRows();
}
function typeById(id){for(var k=0;k<BOOT.exam_types.length;k++)if(String(BOOT.exam_types[k].id)===String(id))return BOOT.exam_types[k];return null;}
function comboItems(q){
  var toks=norm(q).split(' '),out=[];
  for(var k=0;k<BOOT.exam_types.length;k++){
    var t=BOOT.exam_types[k];if(!t.active)continue;
    var n=norm(t.name),ok=true;
    for(var m=0;m<toks.length;m++)if(toks[m]&&n.indexOf(toks[m])<0)ok=false;
    if(ok)out.push(t);
  }
  return out;
}
function showCombo(i){
  var box=$('cl_'+i),inp=document.querySelector('input[data-q="'+i+'"]');
  if(!box||!inp)return;
  var list=comboItems(inp.value),h='';
  for(var k=0;k<list.length;k++)h+='<div class="combo-item" data-act="pickexam" data-i="'+i+'" data-id="'+list[k].id+'">'+esc(list[k].name)+' <span class="muted">— '+money(list[k].price)+'</span></div>';
  if(!list.length)h='<div class="combo-item muted">مفيش فحص بالاسم ده</div>';
  box.innerHTML=h;box.style.display='block';
}
function hideCombos(){var b=document.querySelectorAll('.combo-list');for(var k=0;k<b.length;k++)b[k].style.display='none';}
function pickExam(i,id){
  var t=typeById(id);if(!t)return;
  var e=BK.exams[i];e.exam_type_id=t.id;e.q=t.name;e.price=t.price;e.duration_min=t.duration_min;
  renderRows();
}
function renderRows(){
  var h='';
  for(var i=0;i<BK.exams.length;i++){
    var e=BK.exams[i];
    h+='<div class="row3"><div><label>نوع الفحص (اكتب أو اختار)</label><div class="combo"><input type="text" data-q="'+i+'" autocomplete="off" placeholder="اكتب جزء من اسم الفحص" value="'+esc(e.q||'')+'" style="width:100%"><div class="combo-list" id="cl_'+i+'"></div></div></div>';
    h+='<div><label>السعر</label><input type="number" step="any" data-i="'+i+'" data-f="price" value="'+esc(e.price)+'"></div>';
    h+='<div>'+(BK.exams.length>1?'<button class="sm dng" data-act="delrow" data-i="'+i+'">حذف</button>':'')+'</div></div>';
  }
  $('rows').innerHTML=h;calcTotal();
}
function calcTotal(){var t=0;for(var i=0;i<BK.exams.length;i++)t+=parseFloat(BK.exams[i].price)||0;$('btotal').textContent='إجمالي الفحوصات: '+money(t);}
function bkField(el){
  var i=+el.getAttribute('data-i'),f=el.getAttribute('data-f'),e=BK.exams[i];e[f]=el.value;
  if(f==='exam_type_id'){
    e.price='';e.duration_min='';
    for(var k=0;k<BOOT.exam_types.length;k++){var t=BOOT.exam_types[k];if(String(t.id)===el.value){e.price=t.price;e.duration_min=t.duration_min;}}
    renderRows();
  }else if(f==='price')calcTotal();
}
function saveBooking(){
  if(String($('bpaid').value).replace(/\s+/g,'')==='')return toast('اكتب المبلغ المدفوع (اكتب 0 لو لسه ما دفعش)');
  var d={visit_date:$('bd').value,paid:$('bpaid').value,exams:BK.exams,report_doctor:$('brd').value,technician:$('btc').value};
  if(!d.visit_date)return toast('اختر تاريخ الكشف');
  if(BK.patient)d.patient_id=BK.patient.id;
  else{
    var er=checkName($('pn').value)||checkPhone($('pp').value)||checkAge($('pa').value);
    if(er)return toast(er);
    d.patient_name=$('pn').value;d.patient_phone=$('pp').value;d.patient_age=$('pa').value;d.patient_doctor=$('pd').value;
  }
  for(var i=0;i<BK.exams.length;i++){
    var ex=BK.exams[i];
    if(!ex.exam_type_id){  
      var hit=comboItems(ex.q||''),exact=null;
      for(var k=0;k<hit.length;k++)if(norm(hit[k].name)===norm(ex.q||''))exact=hit[k];
      if(!exact&&hit.length===1&&norm(ex.q||''))exact=hit[0];
      if(!exact)return toast('اختار الفحص رقم '+(i+1)+' من القائمة (مفيش فحص بالاسم اللي كتبته)');
      ex.exam_type_id=exact.id;ex.price=(ex.price===''?exact.price:ex.price);ex.duration_min=exact.duration_min;
    }
  }
  if(d.visit_date!==BOOT.today&&!confirm('تاريخ الحجز '+d.visit_date+(d.visit_date<BOOT.today?' (يوم فات)':' (يوم جاي)')+' مش النهارده. تكمّل الحجز؟'))return;
  api('visit_create',d,function(r){toast('تم حفظ الحجز');BK=null;S.date=r.visit_date;showTab('day');});
}

function doSearch(){
  api('patient_search',{q:S.q},function(r){
    var h='<div class="card">';
    for(var i=0;i<r.length;i++)h+='<div class="bar"><b>'+esc(r[i].name)+'</b> <span class="muted">#'+r[i].id+' • '+esc(r[i].phone||'')+(r[i].age!=null?' • '+r[i].age+' سنة':'')+'</span> <button class="sm" data-act="hist" data-id="'+r[i].id+'">السجل</button> <button class="sm" data-act="bookfor" data-id="'+r[i].id+'" data-name="'+esc(r[i].name)+'" data-phone="'+esc(r[i].phone||'')+'" data-age="'+esc(r[i].age==null?'':r[i].age)+'" data-doctor="'+esc(r[i].doctor||'')+'">حجز جديد</button></div>';
    if(!r.length)h+='<span class="muted">لا نتائج</span>';
    if($('sres'))$('sres').innerHTML=h+'</div>';
  });
}
function loadHist(id){
  S.histId=id;
  api('patient_history',{id:id},function(r){
    if(S.tab!=='patients'||!$('hist'))return;
    var p=r.patient,h='<div class="card"><div class="ch"><div class="big">'+esc(p.name)+' <span class="muted">#'+p.id+' • '+esc(p.phone||'')+(p.age!=null?' • '+p.age+' سنة':'')+'</span></div><div>المتبقي الكلي: <b class="'+(r.due>0?'due':'ok')+'">'+money(r.due)+'</b></div></div>'+(p.doctor?'<div class="muted">الطبيب المعالج: '+esc(p.doctor)+'</div>':'')+(p.notes?'<div class="muted">'+esc(p.notes)+'</div>':'')+'<button data-act="editpatient" data-id="'+p.id+'" data-name="'+esc(p.name)+'" data-phone="'+esc(p.phone||'')+'" data-age="'+esc(p.age==null?'':p.age)+'" data-notes="'+esc(p.notes||'')+'" data-doctor="'+esc(p.doctor||'')+'">تعديل البيانات</button> <button data-act="bookfor" data-id="'+p.id+'" data-name="'+esc(p.name)+'" data-phone="'+esc(p.phone||'')+'" data-age="'+esc(p.age==null?'':p.age)+'" data-doctor="'+esc(p.doctor||'')+'">حجز جديد</button></div>';
    for(var i=0;i<r.visits.length;i++){
      var v=r.visits[i];VIS[v.id]=v;
      h+='<div class="card'+(v.cancelled?' cx':'')+'"><div class="ch"><b>زيارة '+esc(v.visit_date)+'</b><div>الإجمالي '+money(v.total)+' | المدفوع '+money(v.paid)+' | المتبقي <b class="'+(v.remaining>0?'due':'ok')+'">'+money(v.remaining)+'</b></div></div><table><tr><th>الفحص</th><th>السعر</th><th>الحالة</th><th>ملاحظات</th></tr>';
      for(var j=0;j<v.exams.length;j++){var e=v.exams[j];h+='<tr><td>'+esc(e.exam_name)+'</td><td>'+money(e.price)+'</td><td><span class="st st-'+e.status+'">'+STATUS[e.status]+'</span></td><td>'+esc(e.notes||'')+(e.report_doctor?'<div class="muted">طبيب التقرير: '+esc(e.report_doctor)+'</div>':'')+(e.technician?'<div class="muted">الفني: '+esc(e.technician)+'</div>':'')+'</td></tr>';}
      h+='</table>';
      if(v.payments.length){h+='<div class="muted">الدفعات:</div><table>';for(var k=0;k<v.payments.length;k++){var q=v.payments[k];h+='<tr><td>'+esc(String(q.paid_at).substr(0,16))+'</td><td>'+money(q.amount)+'</td><td>'+esc(q.exam_name||'')+'</td><td>'+esc(q.note||'')+'</td></tr>';}h+='</table>';}
      if(!v.cancelled&&v.remaining>0)h+='<button data-act="pay" data-id="'+v.id+'">+ تسجيل دفعة</button>';
      h+='</div>';
    }
    $('hist').innerHTML=h;
  });
}
function patientForm(p,after){
  openForm(p.id?'تعديل بيانات المريض':'مريض جديد',[{name:'name',label:'الاسم',value:p.name||''},{name:'phone',label:'الهاتف (اختياري، 11 رقم)',value:p.phone||''},{name:'age',label:'السن (اختياري)',value:p.age||''},{name:'doctor',label:'الطبيب المعالج (اختياري)',value:p.doctor||''},{name:'notes',label:'ملاحظات',type:'textarea',value:p.notes||''}],function(v,c){
    var er=checkName(v.name)||checkPhone(v.phone)||checkAge(v.age);
    if(er)return c.fail(er);
    v.id=p.id||null;api('patient_save',v,function(r){c.close();if(after){after();return;}S.histId=r.id;showTab('patients');},function(m){c.fail(m);});
  });
}

function loadDaily(){
  api('daily',{from:S.dDay,to:S.dDay},function(r){
    if(S.tab!=='daily'||!$('dres'))return;
    var h='<div class="card"><div class="big">صافي اليومية: '+money(r.total)+' جنيه</div><div class="muted">يوم '+r.from+' — مقبوض '+money(r.paid)+(r.refunded>0?' − مسترد '+money(r.refunded):'')+'</div></div><div class="card"><table><tr><th>الوقت</th><th>المريض</th><th>المبلغ</th><th>التفاصيل</th></tr>';
    if(!r.entries.length)h+='<tr><td colspan="4" class="muted">لا توجد حركة في هذا اليوم.</td></tr>';
    for(var k=0;k<r.entries.length;k++){
      var p=r.entries[k],t=esc(String(p.paid_at).substr(11,5));
      if(p.kind==='refund')h+='<tr style="background:#fdecea"><td>'+t+'</td><td>'+esc(p.patient_name)+'</td><td class="due"><b>− '+money(p.amount)+'</b></td><td class="due">فلوس راحت: '+esc(p.patient_name)+' لغى الحجز <span class="muted">('+esc(p.exam_label||'')+' — حجز يوم '+(p.visit_date||'')+')</span></td></tr>';
      else h+='<tr><td>'+t+'</td><td>'+esc(p.patient_name||'')+(p.patient_id?' <span class="muted">#'+p.patient_id+'</span>':'')+'</td><td><b>'+money(p.amount)+'</b></td><td>'+esc(p.exam_label||'')+' <span class="muted">(حجز يوم '+(p.visit_date||'')+')</span>'+(String(p.paid_at).substr(0,10)!==r.from?' • <span class="muted">اتدفعت يوم '+esc(String(p.paid_at).substr(0,10))+'</span>':'')+(p.note?' • '+esc(p.note):'')+'</td></tr>';
    }
    $('dres').innerHTML=h+'</table></div>';
  });
}
function loadUnpaid(){api('unpaid',{},renderUnpaid);}
function renderUnpaid(d){
  if(S.tab!=='unpaid'||!$('ures'))return;
  VIS={};
  var h='<div class="card"><div class="big">غير مدفوع: '+d.count+' حجز — إجمالي '+money(d.total)+' جنيه</div><div class="muted">الأقدم الأول</div></div>';
  if(!d.visits.length)h+='<div class="card muted">مفيش حد عليه فلوس.</div>';
  h+='<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:12px">';
  for(var i=0;i<d.visits.length;i++){
    var v=d.visits[i],names=[];VIS[v.id]=v;
    for(var j=0;j<v.exams.length;j++)if(v.exams[j].status!=='no_show')names.push(v.exams[j].exam_name);
    h+='<div class="card" style="margin:0"><div class="big">'+esc(v.patient_name)+'</div><div>الفحص: '+esc(names.join('، '))+'</div><div>اليوم: '+esc(v.visit_date)+'</div><div>التليفون: '+esc(v.phone||'—')+'</div><div style="margin:8px 0">المتبقي: <b class="due">'+money(v.remaining)+'</b> <span class="muted">(من '+money(v.total)+')</span></div><button class="pri" data-act="pay" data-id="'+v.id+'">+ دفعة</button> <button data-act="hist" data-id="'+v.patient_id+'">سجل المريض</button></div>';
  }
  h+='</div>';
  if(d.count>d.visits.length)h+='<div class="muted" style="margin-top:8px">معروض أقدم '+d.visits.length+' من '+d.count+'.</div>';
  $('ures').innerHTML=h;
}

function shiftDay(n){S.date=addDays(S.date,n);$('dd').value=S.date;loadDay();}
function onAct(el,type){
  var a=el.getAttribute('data-act'),id=el.getAttribute('data-id');
  if(type==='change'){
    if(a==='status'){var e=EX[id];api('exam_status',{id:+id,version:e.version,status:el.value},function(){},function(m){toast(m);loadDay();});}
    return;
  }
  if(a==='tab'){var nt=el.getAttribute('data-tab');if(S.tab!==nt){if(nt==='day')S.date=BOOT.today;if(nt==='daily')S.dDay=BOOT.today;}showTab(nt);}
  else if(a==='dayprev')shiftDay(-1);else if(a==='daynext')shiftDay(1);
  else if(a==='daytoday'){S.date=BOOT.today;$('dd').value=S.date;loadDay();}
  else if(a==='editexam')editExam(EX[id],true,loadDay);
  else if(a==='up'||a==='down')api('queue_move',{id:+id,dir:a},loadDay);
  else if(a==='pay'){var v=VIS[id],ops=[{v:'',t:'على الحجز كله'}];for(var i=0;i<v.exams.length;i++)if(v.exams[i].status!=='no_show')ops.push({v:v.exams[i].id,t:v.exams[i].exam_name});
    openForm('تسجيل دفعة — المتبقي '+money(v.remaining),[{name:'amount',label:'المبلغ',type:'number',value:v.remaining>0?v.remaining:''},{name:'exam_id',label:'مرتبطة بـ',type:'select',options:ops,value:''},{name:'note',label:'ملاحظة',value:''}],function(f,c){f.visit_id=+id;api('payment_add',f,function(){c.close();refresh();},function(m){c.fail(m);});});}
  else if(a==='move'){var v2=VIS[id];openForm('تغيير موعد الحجز',[{name:'visit_date',label:'التاريخ الجديد',type:'date',value:v2.visit_date},{name:'pin',label:'تثبيت اليومية (الفلوس تفضل محسوبة في يومها الحالي والحالة بس هي اللي تتنقل)',type:'checkbox',value:false}],function(f,c){f.visit_id=+id;api('visit_move',f,function(){c.close();refresh();},function(m){c.fail(m);});});}
  else if(a==='delvisit'){
    var dv=VIS[id],ex=false,k;
    for(k=0;k<dv.exams.length;k++)if(dv.exams[k].status==='in_progress'||dv.exams[k].status==='done')ex=true;
    var now=ex;
    var msg='إلغاء حجز '+dv.patient_name+'؟ الحجز هيتحذف نهائيًا.';
    if(dv.paid>0)msg+=now?(' و'+money(dv.paid)+' جنيه هتتخصم من يومية النهارده وتتسجل كفلوس راحت.'):(' و'+money(dv.paid)+' جنيه هتتشال من يومية يوم الكشف ('+dv.visit_date+').');
    if(confirm(msg))api('visit_delete',{visit_id:+id},function(r){
      toast('تم إلغاء الحجز'+(r.refunded>0?' وخصم '+money(r.refunded)+' من يومية النهارده':(r.removed>0?' وشيل '+money(r.removed)+' من يومية يوم '+r.visit_date:'')));loadDay();});
  }
  else if(a==='editvpat'){var pv=VIS[id];patientForm({id:pv.patient_id,name:pv.patient_name,phone:pv.phone,age:pv.age,notes:pv.patient_notes,doctor:pv.doctor},loadDay);}
  else if(a==='hist'){S.histId=id;S.q='';showTab('patients');}
  else if(a==='search'){S.q=$('sq').value;S.histId=null;$('hist').innerHTML='';doSearch();}
  else if(a==='newpatient')patientForm({});
  else if(a==='editpatient')patientForm({id:id,name:el.getAttribute('data-name'),phone:el.getAttribute('data-phone'),age:el.getAttribute('data-age'),notes:el.getAttribute('data-notes'),doctor:el.getAttribute('data-doctor')});
  else if(a==='bookfor'){BK=newBK();BK.patient={id:id,name:el.getAttribute('data-name'),phone:el.getAttribute('data-phone'),age:el.getAttribute('data-age'),doctor:el.getAttribute('data-doctor')};showTab('booking');}
  else if(a==='dailyprev'){S.dDay=addDays(S.dDay,-1);$('dd2').value=S.dDay;loadDaily();}
  else if(a==='dailynext'){S.dDay=addDays(S.dDay,1);$('dd2').value=S.dDay;loadDaily();}
  else if(a==='dailytoday'){S.dDay=BOOT.today;$('dd2').value=S.dDay;loadDaily();}
  else if(a==='clearpat'){keepBK();BK.patient=null;renderBooking();restoreBK();}
  else if(a==='pickexam'){pickExam(+el.getAttribute('data-i'),el.getAttribute('data-id'));}
  else if(a==='addrow'){BK.exams.push(blankExam());renderRows();}
  else if(a==='delrow'){BK.exams.splice(+el.getAttribute('data-i'),1);renderRows();}
  else if(a==='savebooking')saveBooking();
}
var KEEP={};
function keepBK(){KEEP={d:$('bd').value,p:$('bpaid').value,r:$('brd').value,t:$('btc').value};}
function restoreBK(){$('bd').value=KEEP.d;$('bpaid').value=KEEP.p;$('brd').value=KEEP.r||'';$('btc').value=KEEP.t||'';bdWarn();}
document.addEventListener('click',function(ev){var el=findAct(ev.target);if(el&&el.tagName!=='SELECT')onAct(el,'click');});
document.addEventListener('change',function(ev){
  var t=ev.target;
  if(t.getAttribute&&t.getAttribute('data-f')&&BK){bkField(t);return;}
  var el=findAct(t);if(el&&el.tagName==='SELECT')onAct(el,'change');
});
document.addEventListener('input',function(ev){var t=ev.target;if(t.getAttribute&&t.getAttribute('data-f')&&BK&&(t.getAttribute('data-f')==='exam_name'||t.getAttribute('data-f')==='price'||t.getAttribute('data-f')==='duration_min')){var e=BK.exams[+t.getAttribute('data-i')];e[t.getAttribute('data-f')]=t.value;if(t.getAttribute('data-f')==='price')calcTotal();}});
document.addEventListener('input',function(ev){var t=ev.target;if(t.getAttribute&&t.getAttribute('data-q')!==null&&BK){var i=+t.getAttribute('data-q');BK.exams[i].q=t.value;BK.exams[i].exam_type_id='';showCombo(i);}});
document.addEventListener('focus',function(ev){var t=ev.target;if(t.getAttribute&&t.getAttribute('data-q')!==null&&BK)showCombo(+t.getAttribute('data-q'));},true);
document.addEventListener('keydown',function(ev){
  var t=ev.target;if(!t.getAttribute||t.getAttribute('data-q')===null||!BK)return;
  var i=+t.getAttribute('data-q');
  if(ev.keyCode===13){ev.preventDefault();var l=comboItems(t.value);if(l.length)pickExam(i,l[0].id);}
  else if(ev.keyCode===27)hideCombos();
});
document.addEventListener('click',function(ev){var n=ev.target;while(n&&n!==document){if(n.className&&String(n.className).indexOf('combo')>=0)return;n=n.parentNode;}hideCombos();});
