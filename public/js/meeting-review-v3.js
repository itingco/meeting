(() => {
 'use strict';
 const root=document.getElementById('review3');
 if(!root)return;
 const one=(s,p=root)=>p.querySelector(s);
 const audio=one('#audio3'), deck=one('#deck3'), note=one('#status3');
 const rows=[...root.querySelectorAll('.row3')];
 let active, stop=Infinity, pending=0, dirty=false;
 const stamp=v=>Math.floor(v/60)+':'+String(Math.floor(v%60)).padStart(2,'0');
 const cues=JSON.parse(one('#cues3').textContent);
 const timed=cues.length>0;
 const transcript=document.querySelector('details.transcript pre')?.textContent||'';
 const chunks=transcript.split(/\[Bagian\s+\d+\]/i).map(t=>t.trim());
 if(chunks.length>1)chunks.shift();
 const ignored=new Set('dan yang untuk pada akan dibahas membahas agar dari dengan adalah tidak di ke oleh dalam bahwa harus ada saat secara atau perlu bisa juga sudah sebagai lebih mengenai tentang dilakukan dibutuhkan belum tersebut menjadi setelah sebelum diminta disebutkan jika'.split(' '));
 const words=t=>new Set((t.toLowerCase().match(/[\p{L}\p{N}]+/gu)||[]).filter(w=>!ignored.has(w)&&(w.length>=3||/\d/.test(w))));
 function estimates(duration){
   const result=[];
   chunks.forEach((text,i)=>{
     const tokens=text.split(/\s+/);
     const start=chunks.length===1?0:600*i;
     const len=chunks.length===1?duration:Math.min(600,duration-start);
     if(len<=0)return;
     for(let j=0;j<tokens.length;j+=16){
       result.push([start+j/tokens.length*len,start+Math.min(1,(j+16)/tokens.length)*len,tokens.slice(j,j+16).join(' ')]);
     }
   });
   return result;
 }
 function match(duration){
   const data=timed?cues:estimates(duration);
   const counts=new Map();
   const windows=data.map(([a,b,t],i)=>{
     for(let j=i+1;j<data.length&&j<i+4&&data[j][0]<a+19;j++){
       t+=' '+data[j][2]; b=data[j][1];
     }
     const set=words(t);
     for(const w of set)counts.set(w,(counts.get(w)||0)+1);
     return {a,b,t,set};
   });
   for(const row of rows){
     const button=one('.play3',row);
     if(!button)continue;
     if(row.dataset.a!==''){
       row.clip={a:+row.dataset.a,b:+row.dataset.b,label:'Ditandai manual',t:''};
       button.textContent='▶ '+stamp(row.clip.a)+' · Manual'; continue;
     }
     const terms=words(row.dataset.origin);
     let best=0, found;
     for(const win of windows){
       let score=0,n=0;
       for(const w of terms)if(win.set.has(w)){n++;score+=Math.log(1+windows.length/counts.get(w));}
       if(n>=Math.min(2,terms.size)&&score>best){best=score;found=win;}
     }
     if(found && found.a<duration){
       row.clip={a:Math.max(0,Math.floor(found.a)-(timed?4:20)),b:Math.min(Math.ceil(found.b)+(timed?5:25),duration),
         label:timed?'Saran Whisper':'Perkiraan',t:found.t};
       button.textContent='▶ '+(timed?'Saran ':'≈ ')+stamp(row.clip.a);
     }else{
       row.clip=null;button.textContent='▶ Cari di audio';
     }
   }
 }
 function play(row,clip){
   audio.pause();active=row;
   one('.slot3',row).append(deck);deck.hidden=false;
   const c=clip||{a:0,b:Infinity,t:'Kecocokan kata belum cukup. Cari bagian yang sesuai di rekaman.',label:'Audio lengkap'};
   one('#range3').textContent=c.label+(isFinite(c.b)?' · '+stamp(c.a)+' – '+stamp(c.b):'');
   one('#quote3').textContent=c.t||'';one('#quote3').hidden=!c.t;
   note.textContent='';stop=c.b;pending=c.a;
   if(audio.readyState>0){audio.currentTime=pending;pending=null;}
   audio.play().catch(e=>{if(e.name!=='AbortError')note.textContent='Tekan putar pada pemutar atau cek akses audio.';});
 }
 if(audio){
   match(600*chunks.length);
   audio.addEventListener('loadedmetadata',()=>{
     if(isFinite(audio.duration))match(audio.duration);
     if(pending!==null){audio.currentTime=Math.min(pending,Math.max(0,audio.duration-1));pending=null;}
   });
   audio.addEventListener('timeupdate',()=>{
     if(!audio.paused && !audio.seeking && audio.currentTime>=stop){audio.pause();stop=Infinity;note.textContent='Cuplikan selesai.';}
   });
   one('#close3').onclick=()=>{audio.pause();deck.hidden=true;active=null;};
   one('#back3').onclick=()=>{audio.currentTime=Math.max(0,audio.currentTime-10);};
   one('#more3').onclick=()=>{stop=Infinity; audio.currentTime+=10;};
   one('#all3').onclick=()=>{stop=Infinity;audio.play().catch(()=>{});note.textContent='Memutar rekaman penuh.';};
   audio.preload='metadata';
   if(!timed)audio.load();
 }
 for(const row of rows){
   const button=one('.play3',row);
   if(button)button.onclick=()=>play(row,row.clip);
   const form=one('.form3',row);
   if(!form)continue;
   const edit=one('.edit3',row);
   edit.onclick=()=>{
     if(form.hidden && rows.some(r=>r!==row && one('.form3',r) && !one('.form3',r).hidden)){
       alert('Simpan atau batalkan koreksi yang masih terbuka.');return;
     }
     form.hidden=false;dirty=true;edit.setAttribute('aria-expanded','true');one('textarea',form).focus();
   };
   one('.cancel3',form).onclick=()=>{form.reset();form.hidden=true;dirty=false;edit.setAttribute('aria-expanded','false');};
   const f=form.elements;
   const valid=()=>f.start.value!=='' && f.end.value!=='' && +f.end.value>+f.start.value && +f.start.value>=0 &&
      (!Number.isFinite(audio.duration)||+f.end.value<=Math.ceil(audio.duration));
   if(audio){
     for(const b of form.querySelectorAll('[data-mark]'))b.onclick=()=>{
       if(row!==active||!audio.readyState){alert('Putar audio poin ini terlebih dahulu.');return;}
       const key=b.dataset.mark;
       f[key].value=key==='start'?Math.floor(audio.currentTime):Math.ceil(audio.currentTime);
     };
     one('.test3',form).onclick=()=>{
       if(!valid())return alert('Periksa detik awal dan akhir.');
       play(row,{a:+f.start.value,b:+f.end.value,label:'Uji cuplikan'});
     };
   }
   form.onsubmit=e=>{
     if(audio && (f.start.value||f.end.value) && !valid()){e.preventDefault();alert('Periksa detik awal dan akhir.');return;}
     if(!!f.term.value.trim()!==!!f.preferred.value.trim()){e.preventDefault();alert('Lengkapi kedua kolom istilah.');return;}
     dirty=false;one('[type=submit]',form).disabled=true;
   };
 }
 if(root.dataset.progress){
   const poll=async()=>{
     try{
       const r=await fetch(root.dataset.progress,{headers:{Accept:'application/json'},cache:'no-store'});
       if(r.ok){
         const {state}=await r.json();
         if(!state||state==='done'||state==='failed'){
           if(!dirty&&(!audio||audio.paused))location.reload();
           else one('#index3').textContent='Proses berhenti. Muat ulang setelah selesai meninjau.';
           return;
         }
         one('#index3').textContent='Memproses audio · '+state;
       }
     }catch(e){}
     setTimeout(poll,7000);
   };
   setTimeout(poll,7000);
 }
})();
