var EX = {}, MD = null, TODAY = null;
function init(){
  api('bootstrap',{},function(b){BOOT=b;TODAY=b.today;MD=b.today;badge();load();startWS(refresh);});
  setInterval(function(){var d=new Date();$('clock').textContent=('0'+d.getHours()).slice(-2)+':'+('0'+d.getMinutes()).slice(-2);},1000);
}
function badge(){var b=BOOT.backup;$('bk').innerHTML=b&&b.last_success?'آخر نسخة احتياطية: '+esc(b.last_success):'<span class="due">⚠ لا توجد نسخة احتياطية</span>';}
function refresh(){
  api('bootstrap',{},function(b){
    BOOT=b;badge();
    if(MD===TODAY&&b.today!==TODAY)MD=b.today;  
    TODAY=b.today;
    if(MODAL===0)load();
  },function(){});
}
function load(){api('mri_queue',{date:MD},render);}
function who(e){
  return esc(e.patient_name)+(e.age!=null?' <span class="muted">('+e.age+' سنة)</span>':'');
}
function card(e,cls,title){
  return '<div class="card '+cls+'"><div class="muted">'+title+'</div><div class="big">'+who(e)+'</div><div><bdi>'+esc(e.exam_name)+'</bdi> <span dir="ltr">-</span> <span dir="ltr">'+e.duration_min+'m</span></div>'+(e.doctor?'<div class="muted">الطبيب المعالج: '+esc(e.doctor)+'</div>':'')+'<div class="muted">#'+e.patient_id+' • '+esc(e.phone||'')+(e.visit_notes?' • '+esc(e.visit_notes):'')+(e.notes?' • '+esc(e.notes):'')+'</div>'+(e.report_doctor?'<div class="muted">طبيب التقرير: '+esc(e.report_doctor)+'</div>':'')+(e.technician?'<div class="muted">الفني: '+esc(e.technician)+'</div>':'')+'</div>';
}
function btns(e,isToday){
  var h='';
  if(isToday){
    if(e.status==='booked')h+='<button class="pri" data-act="s" data-s="in_progress" data-id="'+e.id+'">بدء الفحص</button> <button data-act="s" data-s="no_show" data-id="'+e.id+'">لم يحضر</button> ';
    else if(e.status==='in_progress')h+='<button class="pri" data-act="s" data-s="done" data-id="'+e.id+'">انتهى الفحص</button> ';
    else if(e.status==='no_show')h+='<button data-act="s" data-s="booked" data-id="'+e.id+'">رجّعه محجوز</button> ';
  }
  if(e.status==='done')h+='<button class="pri" data-act="repeat" data-id="'+e.id+'">إعادة فحص</button> ';
  return h+'<button class="sm" data-act="edit" data-id="'+e.id+'">تصحيح البيانات</button>';
}
function render(d){
  if(d.date!==MD)return;
  EX={};
  var isToday=d.date===d.today,one=null,done=0,i,e,rows=[];
  for(i=0;i<d.exams.length;i++){e=d.exams[i];EX[e.id]=e;rows.push(e);if(e.status==='done')done++;}
  if(isToday){  
    for(i=0;i<rows.length;i++)if(rows[i].status==='in_progress'){one=rows[i];break;}
    if(!one)for(i=0;i<rows.length;i++)if(rows[i].status==='booked'){one=rows[i];break;}
  }
  var h='';
  if(isToday){
    h+=one?card(one,one.status==='in_progress'?'now':'nxt',one.status==='in_progress'?'الفحص الجاري':'المريض التالي')+'<div class="bar">'+btns(one,true)+'</div>':'<div class="card muted">لا يوجد مريض الآن</div>';
  }
  h+='<div class="card"><div class="ch"><h3>قائمة يوم '+d.date+'</h3><span class="muted">انتهى: '+done+'</span></div><table><tr><th>الدور</th><th>المريض</th><th>الفحص</th><th>المدة</th><th>الوقت المتوقع</th><th>الحالة</th><th></th></tr>';
  if(!rows.length)h+='<tr><td colspan="7" class="muted">لا توجد فحوصات رنين في هذا اليوم.</td></tr>';
  for(i=0;i<rows.length;i++){e=rows[i];
    h+='<tr><td>'+(e.eta?'#'+e.eta.pos:'')+'</td><td><b>'+who(e)+'</b></td><td><bdi>'+esc(e.exam_name)+'</bdi>'+(e.priority>0?' <span class="due">● عاجل</span>':'')+(e.repeat_of?' <span class="muted">(إعادة)</span>':'')+(e.report_doctor?'<div class="muted">طبيب التقرير: '+esc(e.report_doctor)+'</div>':'')+(e.technician?'<div class="muted">الفني: '+esc(e.technician)+'</div>':'')+'</td><td><span dir="ltr">'+e.duration_min+'m</span></td><td>'+(e.eta?(e.eta.eta_min>0?'بعد '+e.eta.eta_min+' د (≈ '+e.eta.eta_at+')':'الآن'):'')+'</td><td><span class="st st-'+e.status+'">'+STATUS[e.status]+'</span></td><td>'+btns(e,isToday)+'</td></tr>';}
  $('main').innerHTML=h+'</table></div>';
}
document.addEventListener('click',function(ev){
  var el=findAct(ev.target);if(!el)return;
  var a=el.getAttribute('data-act'),id=el.getAttribute('data-id'),e=EX[id];
  if(a==='s')api('exam_status',{id:+id,version:e.version,status:el.getAttribute('data-s')},load,function(m){toast(m);load();});
  else if(a==='edit')editExam(e,false,load);
  else if(a==='repeat'){if(confirm('إعادة فحص «'+e.exam_name+'» للمريض '+e.patient_name+'؟ هيتضاف اليوم محجوز بسعر 0.'))api('exam_repeat',{id:+id},function(){toast('تمت إضافة إعادة الفحص لقائمة اليوم');load();});}
});
