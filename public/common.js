var WS_PORT = 8081, BOOT = null, MODAL = 0;
var STATUS = {booked:'محجوز',in_progress:'جاري الفحص',done:'انتهى الفحص',no_show:'لم يحضر'};
var NET = {ws:false, api:true};
function $(id){return document.getElementById(id);}
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function money(n){return Number(n||0).toFixed(2).replace(/\.00$/,'');}
function hhmm(s){return s?String(s).substr(11,5):'';}
function toast(m){var t=$('toast');t.textContent=m;t.style.display='block';clearTimeout(toast.t);toast.t=setTimeout(function(){t.style.display='none';},4500);}
function updConn(){var b=$('conn');if(!b)return;var ok=NET.ws&&NET.api;b.style.display=ok?'none':'block';}
function api(action,data,ok,bad){
  var x=new XMLHttpRequest();
  x.open('POST','api.php?action='+action,true);
  x.setRequestHeader('Content-Type','application/json');
  x.timeout=15000;
  function err(m){NET.api=false;updConn();if(bad)bad(m);else toast(m);}
  x.onload=function(){
    var r;try{r=JSON.parse(x.responseText);}catch(e){return err('رد غير صالح من السيرفر. لم تتم العملية.');}
    NET.api=true;updConn();
    if(r.ok){if(ok)ok(r.data);}
    else{NET.api=true;if(bad)bad(r.error);else toast(r.error);}
  };
  x.onerror=function(){err('تعذر الاتصال بالسيرفر. لم تتم العملية.');};
  x.ontimeout=function(){err('انتهت مهلة الاتصال بالسيرفر. لم تتم العملية.');};
  x.send(JSON.stringify(data||{}));
}
function startWS(onChange){
  var timer=null;
  function fire(){clearTimeout(timer);timer=setTimeout(onChange,150);}
  function open(){
    var ws;
    try{ws=new WebSocket('ws://'+location.hostname+':'+WS_PORT);}catch(e){setTimeout(open,3000);return;}
    ws.onopen=function(){NET.ws=true;updConn();onChange();};
    ws.onmessage=function(m){if(m.data==='changed')fire();};
    ws.onclose=function(){NET.ws=false;updConn();setTimeout(open,3000);};
  }
  open();
  setInterval(onChange,60000);
}
function openForm(title,fields,onOk,okLabel){
  var o=document.createElement('div');o.className='modal';
  var h='<div class="box"><h3>'+esc(title)+'</h3><div class="err" id="fErr"></div>';
  for(var i=0;i<fields.length;i++){
    var f=fields[i],id='f_'+f.name,v=f.value==null?'':f.value;
    h+='<label>'+esc(f.label)+'</label>';
    if(f.type==='select'){
      h+='<select id="'+id+'">';
      for(var k=0;k<f.options.length;k++){var op=f.options[k];h+='<option value="'+esc(op.v)+'"'+(String(op.v)===String(v)?' selected':'')+'>'+esc(op.t)+'</option>';}
      h+='</select>';
    }else if(f.type==='checkbox'){h+='<input type="checkbox" id="'+id+'"'+(v?' checked':'')+'>';}
    else if(f.type==='textarea'){h+='<textarea id="'+id+'" rows="3">'+esc(v)+'</textarea>';}
    else{h+='<input type="'+(f.type||'text')+'" id="'+id+'" value="'+esc(v)+'"'+(f.type==='number'?' step="any"':'')+'>';}
  }
  h+='<div class="btns"><button class="pri" id="fOk">'+(okLabel||'حفظ')+'</button><button id="fCancel">إلغاء</button></div></div>';
  o.innerHTML=h;document.body.appendChild(o);MODAL++;
  var closed=false;
  function close(){if(closed)return;closed=true;MODAL--;document.body.removeChild(o);}
  $('fCancel').onclick=close;
  $('fOk').onclick=function(){
    var vals={};
    for(var i=0;i<fields.length;i++){var f=fields[i],el=$('f_'+f.name);vals[f.name]=f.type==='checkbox'?el.checked:el.value;}
    var btn=$('fOk');btn.disabled=true;$('fErr').textContent='';
    onOk(vals,{close:close,fail:function(m){btn.disabled=false;$('fErr').textContent=m;}});
  };
}
function editExam(e,full,done){
  var f=[{name:'exam_name',label:'اسم الفحص',value:e.exam_name},
         {name:'duration_min',label:'المدة المتوقعة (دقيقة)',type:'number',value:e.duration_min}];
  if(full){f.push({name:'price',label:'السعر',type:'number',value:e.price});f.push({name:'priority',label:'حالة عاجلة (أولوية)',type:'checkbox',value:e.priority>0});}
  f.push({name:'report_doctor',label:'طبيب التقرير (اختياري)',value:e.report_doctor||''});
  f.push({name:'technician',label:'الفني (اختياري)',value:e.technician||''});
  f.push({name:'notes',label:'ملاحظات',type:'textarea',value:e.notes||''});
  openForm('تعديل الفحص',f,function(v,c){
    var d={id:e.id,version:e.version,exam_name:v.exam_name,duration_min:v.duration_min,notes:v.notes,report_doctor:v.report_doctor,technician:v.technician,priority:full?v.priority:e.priority>0};
    d.price=full?v.price:e.price;
    api('exam_update',d,function(){c.close();if(done)done();},function(m){c.fail(m);});
  });
}
function findAct(el){while(el&&el!==document){if(el.getAttribute&&el.getAttribute('data-act'))return el;el=el.parentNode;}return null;}

function toLatin(s){return String(s==null?'':s).replace(/[\u0660-\u0669]/g,function(d){return d.charCodeAt(0)-1632;}).replace(/[\u06F0-\u06F9]/g,function(d){return d.charCodeAt(0)-1776;});}
function checkName(s){
  s=String(s==null?'':s).replace(/^\s+|\s+$/g,'');
  if(!s)return 'اكتب اسم المريض';
  if(!/^[A-Za-z\u0621-\u064A\u064B-\u0652\u0671-\u06D3\s.'\-]+$/.test(s))return 'الاسم لازم يكون حروف فقط (بدون أرقام أو رموز)';
  return '';
}
function checkPhone(s){
  s=toLatin(s).replace(/\s+/g,'');
  if(!s)return '';
  if(!/^01[0125][0-9]{8}$/.test(s))return 'رقم الهاتف لازم 11 رقم ويبدأ بـ 010 أو 011 أو 012 أو 015';
  return '';
}
function checkAge(s){
  s=toLatin(s).replace(/\s+/g,'');
  if(!s)return '';
  if(!/^[0-9]{1,3}$/.test(s)||parseInt(s,10)>120)return 'السن غير صحيح (من 0 إلى 120)';
  return '';
}
function addDays(s,n){
  var p=s.split('-'),d=new Date(+p[0],+p[1]-1,+p[2]+n);
  return d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2);
}

function norm(s){
  s=toLatin(String(s==null?'':s)).toLowerCase();
  s=s.replace(/[\u064B-\u0652\u0640]/g,'').replace(/[\u0622\u0623\u0625]/g,'\u0627').replace(/\u0649/g,'\u064A').replace(/\u0629/g,'\u0647').replace(/\s+/g,' ').replace(/^ | $/g,'');
  return s;
}
