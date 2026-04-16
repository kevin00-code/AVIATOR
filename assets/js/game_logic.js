/* BET AVIATOR — game_logic.js
 * Reads config from window.GAME_CFG set by dashboard.php
 * No PHP here — pure JS only
 */
'use strict';
// ══ HELPERS ══════════════════════════════════════
function openModal(id){ document.getElementById(id).classList.add('show') }
function closeModal(id){ document.getElementById(id).classList.remove('show') }
document.querySelectorAll('.modal-bg').forEach(m=>m.addEventListener('click',e=>{ if(e.target===m) m.classList.remove('show') }));

// ── SIDE PANEL POSITION (overlay fixed, accounts for topbar+strip height) ──
function positionSidePanels(){
  const topbar = document.querySelector('.topbar');
  const strip  = document.querySelector('.hist-strip');
  if(!topbar||!strip) return;
  const offset = topbar.offsetHeight + strip.offsetHeight;
  const h = window.innerHeight - offset - 64; // 64 = bnav height
  document.querySelectorAll('.side-col').forEach(el=>{
    el.style.top    = offset+'px';
    el.style.height = h+'px';
  });
}
positionSidePanels();
window.addEventListener('resize', positionSidePanels);

function switchTab(t){
  const overlay=document.getElementById('tabOverlay');
  if(t==='game'){
    // Close overlay
    overlay.classList.remove('active');
    ['game','bets','wallet','menu'].forEach(x=>{
      document.getElementById('nav-'+x).classList.toggle('active',x==='game');
    });
    return;
  }
  // Show overlay and activate panel
  overlay.classList.add('active');
  ['game','bets','wallet','menu'].forEach(x=>{
    document.getElementById('panel-'+x).classList.toggle('active',x===t);
    document.getElementById('nav-'+x).classList.toggle('active',x===t);
  });
}
function closeTabOverlay(e){
  // Close when clicking the dark backdrop (not the sheet itself)
  if(e.target===document.getElementById('tabOverlay')) switchTab('game');
}
function subTab(group,idx){
  document.querySelectorAll('#panel-'+group+' .p-tab').forEach((b,i)=>b.classList.toggle('active',i===idx));
  document.querySelectorAll('#panel-'+group+' .p-sub').forEach((s,i)=>s.classList.toggle('active',i===idx));
}

function setBet(v){ document.getElementById('betAmount').value=v }
function adjBet(d){ const e=document.getElementById('betAmount'); e.value=Math.max(10,(parseFloat(e.value)||0)+d) }
// AUTO mode: toggles on/off, persists across rounds until deactivated
function setMode(m){
  if(m==='auto'){
    autoActive=!autoActive;
    const btn=document.getElementById('modeAuto');
    const dot=btn ? btn.querySelector('.mode-dot') : null;
    if(dot){
      dot.style.background=autoActive?'#00e676':'#333';
      dot.style.boxShadow=autoActive?'0 0 6px #00e676':'none';
    }
    if(btn) btn.classList.toggle('active',autoActive);
    if(autoActive){
      showMsg('🤖 AUTO mode ON — will auto-bet & auto-cashout','var(--green)');
      if((gState==='countdown'||gState==='waiting') && !betActive && !queuedBet){
        placeAutoBet();
      }
    } else {
      autoRunning=false;
      showMsg('⏹ AUTO mode OFF','var(--t3)');
    }
    // Persist auto state across page refresh
    try{ sessionStorage.setItem('aviator_auto', autoActive?'1':'0'); }catch(e){}
  }
}

// ══ SIDE CANVAS PLANES ═══════════════════════════
function initSideCanvas(canvasId, mirror){
  const c = document.getElementById(canvasId);
  if(!c) return;
  const ctx = c.getContext('2d');
  const planes = [];

  function resize(){
    const w=c.offsetWidth||c.parentElement.offsetWidth||160;
    const h=c.offsetHeight||parseInt(getComputedStyle(c).height)||200;
    if(w>0) c.width=w;
    if(h>0) c.height=h;
  }
  resize();
  window.addEventListener('resize', resize);

  // Spawn multiple planes
  for(let i=0;i<4;i++) planes.push(spawnPlane(c,i));

  function spawnPlane(c, offset){
    return {
      x: mirror ? c.width + 30 + offset*80 : -30 - offset*80,
      y: 30 + Math.random() * (c.height - 80),
      speed: (0.4 + Math.random()*0.5) * (mirror?-1:1),
      scale: 0.5 + Math.random()*0.4,
      trail: [],
      opacity: 0.15 + Math.random()*0.5,
    };
  }

  function drawSidePlane(p){
    const x=p.x, y=p.y, s=p.scale, flip=mirror?-1:1;
    ctx.save();
    ctx.globalAlpha=p.opacity;
    ctx.translate(x,y);
    ctx.scale(flip*s, s);

    // Trail
    if(p.trail.length>1){
      const tg=ctx.createLinearGradient(-40,0,0,0);
      tg.addColorStop(0,'rgba(232,25,44,0)');
      tg.addColorStop(1,'rgba(232,25,44,0.6)');
      ctx.strokeStyle=tg; ctx.lineWidth=2;
      ctx.beginPath();
      p.trail.forEach((pt,i)=>{
        const tx=(pt.x-x)/s*flip, ty=(pt.y-y)/s;
        i===0?ctx.moveTo(tx,ty):ctx.lineTo(tx,ty);
      });
      ctx.stroke();
    }

    // Body
    ctx.fillStyle='rgba(232,25,44,0.85)';
    ctx.shadowColor='#e8192c'; ctx.shadowBlur=8;
    ctx.beginPath(); ctx.moveTo(14,0); ctx.lineTo(-8,-3.5); ctx.lineTo(-10,0); ctx.lineTo(-8,3.5); ctx.closePath(); ctx.fill();
    // Wings
    ctx.beginPath(); ctx.moveTo(1,0); ctx.lineTo(-5,-10); ctx.lineTo(-8,-9); ctx.lineTo(-4,0); ctx.closePath(); ctx.fill();
    ctx.beginPath(); ctx.moveTo(1,0); ctx.lineTo(-5,10); ctx.lineTo(-8,9); ctx.lineTo(-4,0); ctx.closePath(); ctx.fill();
    // Tail
    ctx.beginPath(); ctx.moveTo(-8,0); ctx.lineTo(-11,-6); ctx.lineTo(-11,0); ctx.closePath(); ctx.fill();
    ctx.shadowBlur=0;
    ctx.restore();
  }

  function animate(){
    ctx.clearRect(0,0,c.width,c.height);
    // Subtle grid lines
    ctx.strokeStyle='rgba(255,255,255,0.03)'; ctx.lineWidth=1;
    for(let g=1;g<4;g++){
      ctx.beginPath(); ctx.moveTo(0,c.height*g/4); ctx.lineTo(c.width,c.height*g/4); ctx.stroke();
    }
    planes.forEach((p,idx)=>{
      p.trail.push({x:p.x,y:p.y});
      if(p.trail.length>18) p.trail.shift();
      p.x += p.speed * 1.2;
      p.y += Math.sin(Date.now()/1200 + idx*1.5) * 0.3;
      drawSidePlane(p);
      // Reset when off screen
      if(mirror && p.x < -50) Object.assign(p, spawnPlane(c,0), {x:c.width+30, trail:[]});
      if(!mirror && p.x > c.width+50) Object.assign(p, spawnPlane(c,0), {x:-30, trail:[]});
    });
    requestAnimationFrame(animate);
  }
  animate();
}

// Init both side canvases
initSideCanvas('leftSideCanvas', false);
initSideCanvas('rightSideCanvas', true);

// ══ AUDIO ENGINE — FLYBY / WHOOSH SYSTEM ════════════════
// Sound design:
//   Round start  → sharp rising whoosh (plane taking off)
//   Flying       → continuous air-rush rising in pitch/volume with multiplier
//   Win cashout  → quick upward chime ding
//   Crash        → doppler-down whoosh + impact thud
const AudioAPI=window.AudioContext||window.webkitAudioContext;
let actx=null,bgNodes=[],audioReady=false,engineRunning=false;

function initAudio(){
  if(audioReady)return;
  actx=new AudioAPI();audioReady=true;
  playTakeoffWhoosh();
}

function makeNoiseBuf(secs){
  const buf=actx.createBuffer(1,actx.sampleRate*secs,actx.sampleRate);
  const d=buf.getChannelData(0);
  for(let i=0;i<d.length;i++)d[i]=(Math.random()*2-1);
  return buf;
}

// Sharp rising whoosh when plane takes off
function playTakeoffWhoosh(){
  if(!actx)return;
  const dur=1.4,now=actx.currentTime;

  const master=actx.createGain();
  master.gain.setValueAtTime(0,now);
  master.gain.linearRampToValueAtTime(0.22,now+0.04);
  master.gain.exponentialRampToValueAtTime(0.001,now+dur);
  master.connect(actx.destination);

  // Noise sweep — the "whoosh" body
  const src=actx.createBufferSource();
  src.buffer=makeNoiseBuf(2);
  const hp=actx.createBiquadFilter();hp.type='highpass';
  hp.frequency.setValueAtTime(80,now);
  hp.frequency.exponentialRampToValueAtTime(3200,now+dur);
  const bp=actx.createBiquadFilter();bp.type='bandpass';
  bp.frequency.setValueAtTime(200,now);
  bp.frequency.exponentialRampToValueAtTime(4000,now+dur);
  bp.Q.value=0.7;
  src.connect(hp);hp.connect(bp);bp.connect(master);src.start();src.stop(now+dur+0.1);

  // Tone sweep — the whistle riding over the noise
  const osc=actx.createOscillator();osc.type='sine';
  const og=actx.createGain();
  osc.frequency.setValueAtTime(180,now);
  osc.frequency.exponentialRampToValueAtTime(1800,now+dur*0.85);
  og.gain.setValueAtTime(0,now);
  og.gain.linearRampToValueAtTime(0.12,now+0.05);
  og.gain.exponentialRampToValueAtTime(0.001,now+dur);
  osc.connect(og);og.connect(actx.destination);
  osc.start();osc.stop(now+dur+0.1);

  setTimeout(startAirRush,(dur*0.6)*1000);
}

// Continuous rushing air while plane flies
function startAirRush(){
  stopBgMusic();if(!actx)return;
  engineRunning=true;
  const master=actx.createGain();
  master.gain.value=0.06;
  master.connect(actx.destination);
  bgNodes=[master];

  function windLayer(freq,q,vol){
    const src=actx.createBufferSource();
    src.buffer=makeNoiseBuf(3);src.loop=true;
    const bp=actx.createBiquadFilter();bp.type='bandpass';
    bp.frequency.value=freq;bp.Q.value=q;
    const g=actx.createGain();g.gain.value=vol;
    src.connect(bp);bp.connect(g);g.connect(master);
    src.start();bgNodes.push(src,bp,g);
  }

  windLayer(320, 0.6, 1.0);   // low whoosh body
  windLayer(1400, 0.8, 0.5);  // mid air hiss
  windLayer(3500, 1.2, 0.25); // high whistle

  // Flutter LFO — subtle turbulence feel
  const lfo=actx.createOscillator();lfo.type='sine';lfo.frequency.value=5.5;
  const lfoG=actx.createGain();lfoG.gain.value=0.018;
  lfo.connect(lfoG);lfoG.connect(master.gain);
  lfo.start();bgNodes.push(lfo,lfoG);
}

// Ramps volume + pitch up as multiplier climbs
function setEngineIntensity(m){
  if(!actx||!bgNodes.length)return;
  const master=bgNodes[0];if(!master||!master.gain)return;
  const vol=Math.min(0.28,0.06+Math.log(m)*0.06);
  master.gain.setTargetAtTime(vol,actx.currentTime,0.4);
  const bpNode=bgNodes[2];
  if(bpNode&&bpNode.frequency){
    const freq=Math.min(2200,320+Math.log(m)*380);
    bpNode.frequency.setTargetAtTime(freq,actx.currentTime,0.5);
  }
}

function stopBgMusic(){
  engineRunning=false;
  bgNodes.forEach(n=>{try{if(n.stop)n.stop()}catch(e){}try{if(n.disconnect)n.disconnect()}catch(e){}});
  bgNodes=[];
}

// Doppler-down whoosh + thud on crash
function crashSound(){
  if(!actx)return;
  stopBgMusic();
  const now=actx.currentTime;

  // Doppler pitch drop
  const osc=actx.createOscillator();osc.type='sawtooth';
  const og=actx.createGain();
  osc.frequency.setValueAtTime(900,now);
  osc.frequency.exponentialRampToValueAtTime(55,now+0.9);
  og.gain.setValueAtTime(0,now);
  og.gain.linearRampToValueAtTime(0.28,now+0.04);
  og.gain.exponentialRampToValueAtTime(0.001,now+0.95);
  osc.connect(og);og.connect(actx.destination);osc.start();osc.stop(now+1.0);

  // Descending noise whoosh
  const src=actx.createBufferSource();src.buffer=makeNoiseBuf(2);
  const hp=actx.createBiquadFilter();hp.type='highpass';
  hp.frequency.setValueAtTime(3000,now);
  hp.frequency.exponentialRampToValueAtTime(60,now+0.85);
  const ng=actx.createGain();
  ng.gain.setValueAtTime(0.18,now);
  ng.gain.exponentialRampToValueAtTime(0.001,now+0.9);
  src.connect(hp);hp.connect(ng);ng.connect(actx.destination);
  src.start();src.stop(now+1.0);

  // Impact thud
  const thud=actx.createOscillator();thud.type='sine';
  const tg=actx.createGain();
  thud.frequency.setValueAtTime(140,now+0.85);
  thud.frequency.exponentialRampToValueAtTime(28,now+1.25);
  tg.gain.setValueAtTime(0,now+0.82);
  tg.gain.linearRampToValueAtTime(0.55,now+0.87);
  tg.gain.exponentialRampToValueAtTime(0.001,now+1.3);
  thud.connect(tg);tg.connect(actx.destination);thud.start(now+0.82);thud.stop(now+1.35);

  setTimeout(()=>{if(audioReady)playTakeoffWhoosh();},4800);
}

// Short upward chime when player cashes out
function winDing(){
  if(!actx)return;
  const now=actx.currentTime;
  [523,659,784,1047].forEach((freq,i)=>{
    const o=actx.createOscillator(),g=actx.createGain();
    o.type='sine';o.frequency.value=freq;
    g.gain.setValueAtTime(0,now+i*0.07);
    g.gain.linearRampToValueAtTime(0.11,now+i*0.07+0.02);
    g.gain.exponentialRampToValueAtTime(0.001,now+i*0.07+0.32);
    o.connect(g);g.connect(actx.destination);o.start(now+i*0.07);o.stop(now+i*0.07+0.38);
  });
}

let muted=false;
function toggleMute(){
  muted=!muted;
  const btn=document.getElementById('muteBtn');
  if(muted){
    if(actx) actx.suspend();
    if(btn) btn.textContent='🔇';
    btn.style.borderColor='rgba(232,25,44,.5)';
  } else {
    if(actx) actx.resume(); else { initAudio(); }
    if(btn) btn.textContent='🔊';
    btn.style.borderColor='rgba(255,255,255,.12)';
  }
}

['click','touchstart','keydown'].forEach(ev=>
  document.addEventListener(ev,initAudio,{once:true})
);
setTimeout(()=>{try{initAudio();}catch(e){}},800);

// ══ MAIN GAME ENGINE ══════════════════════════════
// ── Game state ────────────────────────────────────────────────────────────────
let gState='waiting';   // 'waiting'|'countdown'|'flying'|'crashed'
let mult=1.00, animF, cdAnimF;
let betActive=false;    // user has an active bet in the CURRENT round
let betAmt=0;           // amount currently risked
let queuedBet=0;        // bet placed during flying — activates next round
let roundId=0;          // server round ID
let betCancelled=false; // flag: user cancelled bet before round started
let autoActive=false;   // AUTO mode is ON (green dot)
let autoRunning=false;  // auto-mode currently has a bet in flight

const gc=document.getElementById('gameCanvas'), gctx=gc.getContext('2d');
const pts=[], maxP=180;
let crashAt=1.50, elapsed=0, lastT=null, pAngle=0;
let flyAway=false, flyX=0, flyY=0, flyVX=0, flyVY=0;
let cdSec=5, cdInterval=null;
const PLANE_X=0.78;

// Crash point is server-generated — client uses it only AFTER crash is confirmed
let serverCrashAt=null;

// Speed: Math.exp(elapsed*0.0866) matches original game feel

// ── Canvas sizing — always reliable ──
function rCv(){
  const parent=gc.parentElement;
  const w=parent?parent.clientWidth:window.innerWidth;
  const cssH=parseInt(getComputedStyle(gc).height)||240;
  gc.width=Math.max(w,200);
  gc.height=Math.max(cssH,180);
}
window.addEventListener('resize',()=>{ rCv(); });

// ── Y mapping: multiplier → canvas Y coord ──
function mY(m,H){
  const top=Math.max(crashAt,mult)*1.1;
  return H-20-((m-1)/(top-1+0.001))*(H-60);
}
// ── X mapping: point index → canvas X coord ──
function iX(i,W){
  const li=Math.max(pts.length-1,1);
  return 40+(W-60)*(i/li)*PLANE_X;
}

// ── Draw the plane ──
function drawPlane(x,y,angle,alpha=1){
  gctx.save();
  gctx.globalAlpha=alpha;
  gctx.translate(x,y);
  gctx.rotate(angle);
  // Glow
  gctx.shadowColor='#ff6b1a'; gctx.shadowBlur=20;
  // Flame
  const fg=gctx.createLinearGradient(-44,0,-14,0);
  fg.addColorStop(0,'rgba(255,107,26,0)');
  fg.addColorStop(0.6,'rgba(255,107,26,0.7)');
  fg.addColorStop(1,'rgba(255,200,50,0.9)');
  gctx.fillStyle=fg;
  gctx.beginPath();
  gctx.moveTo(-14,-3); gctx.lineTo(-44,0); gctx.lineTo(-14,3);
  gctx.closePath(); gctx.fill();
  // Body
  gctx.shadowColor='rgba(255,255,255,0.4)'; gctx.shadowBlur=8;
  gctx.fillStyle='#ffffff';
  gctx.beginPath();
  gctx.moveTo(22,0); gctx.lineTo(-10,-5); gctx.lineTo(-14,0); gctx.lineTo(-10,5);
  gctx.closePath(); gctx.fill();
  // Wings
  gctx.beginPath();
  gctx.moveTo(2,0); gctx.lineTo(-8,-17); gctx.lineTo(-12,-15); gctx.lineTo(-5,0);
  gctx.closePath(); gctx.fill();
  gctx.beginPath();
  gctx.moveTo(2,0); gctx.lineTo(-8,17); gctx.lineTo(-12,15); gctx.lineTo(-5,0);
  gctx.closePath(); gctx.fill();
  // Tail fin
  gctx.beginPath();
  gctx.moveTo(-10,0); gctx.lineTo(-15,-9); gctx.lineTo(-15,0);
  gctx.closePath(); gctx.fill();
  gctx.shadowBlur=0; gctx.restore();
}

// ── Draw the full graph frame ──
function drawGraph(){
  const W=gc.width, H=gc.height;
  if(W<10||H<10) return;
  gctx.clearRect(0,0,W,H);

  const crashed=(gState==='crashed');
  const curveColor=crashed?'#ff4444':'#e8192c';

  // ── Y-axis grid lines & labels ──
  const ySteps=[1,1.5,2,3,5,10,20,50,100];
  const topVal=Math.max(crashed?mult:mult,crashAt)*1.15;
  gctx.setLineDash([3,7]); gctx.lineWidth=1;
  gctx.font='bold 10px monospace'; gctx.textAlign='left'; gctx.textBaseline='middle';
  ySteps.forEach(v=>{
    if(v>topVal+0.5) return;
    const y=mY(v,H);
    if(y<8||y>H-24) return;
    gctx.strokeStyle='rgba(255,255,255,0.06)';
    gctx.beginPath(); gctx.moveTo(40,y); gctx.lineTo(W,y); gctx.stroke();
    gctx.fillStyle='rgba(255,255,255,0.28)';
    gctx.fillText(v+'×',4,y);
  });
  gctx.setLineDash([]);

  // ── X-axis time scale (scrolls) ──
  const totalSecs=Math.max(elapsed,0.1);
  const xStep=W>400?2:1; // every 2s or 1s
  gctx.font='bold 9px monospace'; gctx.textAlign='center'; gctx.textBaseline='top';
  for(let s=0;s<=Math.ceil(totalSecs)+1;s+=xStep){
    const frac=s/totalSecs;
    const x=40+(W-60)*frac*PLANE_X;
    if(x<40||x>W-10) continue;
    gctx.strokeStyle='rgba(255,255,255,0.05)';
    gctx.lineWidth=1;
    gctx.beginPath(); gctx.moveTo(x,0); gctx.lineTo(x,H-20); gctx.stroke();
    gctx.fillStyle='rgba(255,255,255,0.2)';
    gctx.fillText(s+'s',x,H-18);
  }

  // ── X-axis baseline ──
  gctx.strokeStyle='rgba(255,255,255,0.12)'; gctx.lineWidth=1;
  gctx.beginPath(); gctx.moveTo(40,H-20); gctx.lineTo(W,H-20); gctx.stroke();

  if(pts.length<2) return;

  // ── Fill under curve ──
  gctx.beginPath();
  pts.forEach((p,i)=>{ const x=iX(i,W),y=mY(p,H); i===0?gctx.moveTo(x,y):gctx.lineTo(x,y) });
  gctx.lineTo(iX(pts.length-1,W),H-20); gctx.lineTo(iX(0,W),H-20); gctx.closePath();
  const grad=gctx.createLinearGradient(0,0,0,H);
  grad.addColorStop(0,crashed?'rgba(255,68,68,0.25)':'rgba(232,25,44,0.22)');
  grad.addColorStop(1,'rgba(232,25,44,0)');
  gctx.fillStyle=grad; gctx.fill();

  // ── Curve line ──
  gctx.beginPath();
  pts.forEach((p,i)=>{ const x=iX(i,W),y=mY(p,H); i===0?gctx.moveTo(x,y):gctx.lineTo(x,y) });
  gctx.strokeStyle=curveColor; gctx.lineWidth=3; gctx.lineJoin='round';
  gctx.shadowColor=curveColor; gctx.shadowBlur=6; gctx.stroke(); gctx.shadowBlur=0;

  // ── Plane angle from last curve points ──
  const li=pts.length-1;
  if(li>=1){
    const dx=iX(li,W)-iX(li-1,W);
    const dy=mY(pts[li],H)-mY(pts[li-1],H);
    const raw=Math.atan2(dy,dx);
    pAngle+=(raw-pAngle)*0.15;
    pAngle=Math.max(-Math.PI/2.5,Math.min(0.1,pAngle));
  }

  if(flyAway){
    flyX+=flyVX; flyY+=flyVY; flyVY-=0.4; flyVX+=0.1;
    drawPlane(flyX,flyY,Math.atan2(flyVY,flyVX));
  } else if(!crashed){
    const wave = (Math.sin(Date.now() / 700) * 4) + (Math.sin(Date.now()/280)*1.8) + (Math.sin(Date.now()/110)*0.7);
    drawPlane(iX(li,W), mY(pts[li],H) + wave, pAngle + wave * 0.012);
  }
}

// ── Countdown screen ──
function startCountdown(){
  gState='countdown'; cdSec=5;
  clearInterval(cdInterval); cancelAnimationFrame(cdAnimF); cancelAnimationFrame(animF);
  setMult('',false);
  document.getElementById('cStatus').textContent='PLACE YOUR BETS';
  pts.length=0; flyAway=false; elapsed=0; serverCrashAt=null; betCancelled=false;
  rCv();

  // Generate new round on server — get round_id back
  fetch('api/round_manager.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({action:'generate_round',csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(d.success && d.round_id){
      roundId=d.round_id;
      // Auto-mode: place bet now that we have a valid roundId
      if(autoActive && !betActive && !queuedBet){
        setTimeout(placeAutoBet, 300); // small delay so countdown renders first
      }
    } else {
      console.error('generate_round failed:', d);
    }
  }).catch(e=>{ console.error('generate_round error:',e); });

  startCountdownBetting(); // bots start placing bets during countdown

  function drawCd(){
    if(gState!=='countdown') return;
    const W=gc.width, H=gc.height;
    if(W<10||H<10){ cdAnimF=requestAnimationFrame(drawCd); return; }
    gctx.clearRect(0,0,W,H);

    // Subtle grid
    gctx.strokeStyle='rgba(255,255,255,0.03)'; gctx.lineWidth=1;
    for(let i=1;i<5;i++){
      gctx.beginPath(); gctx.moveTo(0,H*i/5); gctx.lineTo(W,H*i/5); gctx.stroke();
      gctx.beginPath(); gctx.moveTo(W*i/5,0); gctx.lineTo(W*i/5,H); gctx.stroke();
    }

    // Plane bobbing at bottom-left
    const bx=W*0.15, by=H*0.72+Math.sin(Date.now()/300)*6;
    drawPlane(bx,by,-0.12);

    // Centre countdown circle
    const cx=W/2, cy=H/2-10;
    const R=Math.min(W,H)*0.14;
    const frac=(cdSec-(Date.now()%1000)/1000)/5;

    // Outer ring bg
    gctx.strokeStyle='rgba(255,255,255,0.08)'; gctx.lineWidth=4;
    gctx.beginPath(); gctx.arc(cx,cy,R,0,Math.PI*2); gctx.stroke();
    // Progress arc
    gctx.strokeStyle='#e8192c'; gctx.lineWidth=4; gctx.lineCap='round';
    gctx.beginPath();
    gctx.arc(cx,cy,R,-Math.PI/2,-Math.PI/2+frac*Math.PI*2);
    gctx.stroke();

    // "NEXT ROUND IN"
    gctx.textAlign='center'; gctx.textBaseline='middle';
    gctx.font='700 '+Math.floor(Math.min(W,H)*0.038)+'px monospace';
    gctx.fillStyle='rgba(255,255,255,0.3)';
    gctx.fillText('NEXT ROUND IN',cx,cy-R-18);

    // Big number
    const fontSize=Math.floor(R*1.4);
    gctx.font='900 '+fontSize+'px monospace';
    gctx.fillStyle='#fff';
    gctx.shadowColor='#e8192c'; gctx.shadowBlur=30;
    gctx.fillText(cdSec,cx,cy+2);
    gctx.shadowBlur=0;

    // "PLACE YOUR BETS"
    gctx.font='600 '+Math.floor(Math.min(W,H)*0.033)+'px monospace';
    gctx.fillStyle='rgba(0,230,118,0.8)';
    gctx.fillText('💰 PLACE YOUR BETS',cx,cy+R+20);

    cdAnimF=requestAnimationFrame(drawCd);
  }
  drawCd();

  cdInterval=setInterval(()=>{
    cdSec--;
    if(cdSec<=0){ clearInterval(cdInterval); cancelAnimationFrame(cdAnimF); startRound(0); }
  },1000);
}

// Server crash check — called every ~250ms during flight
let lastCrashCheck=0;
function checkServerCrash(){
  if(!roundId||gState!=='flying') return;
  const now=Date.now();
  if(now-lastCrashCheck<250) return;
  lastCrashCheck=now;
  fetch('api/round_manager.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({action:'check_crash',round_id:roundId,mult:parseFloat(mult.toFixed(2)),csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(d.success&&d.crashed&&gState==='flying'){
      serverCrashAt=d.crash_at||mult;
      mult=serverCrashAt;
      gState='crashed';
      doCrash();
    }
  }).catch(()=>{});
}

function gameLoop(ts){
  if(!lastT) lastT=ts;
  const dt=Math.min((ts-lastT)/1000,0.1); lastT=ts;
  if(gState==='flying'){
    elapsed+=dt;
    mult=parseFloat(Math.exp(elapsed*0.0866).toFixed(2));
    if(mult<1) mult=1;
    // Server is authoritative — client crash is a fallback only
    if(mult>=crashAt){ mult=crashAt; gState='crashed'; doCrash(); return; }
    setMult(mult.toFixed(2)+'×',false);
    setEngineIntensity(mult);
    tickBotCashouts();
    pts.push(mult); if(pts.length>maxP) pts.shift();
    // Auto-cashout — triggers at the user's target multiplier
    if(autoActive&&betActive){
      const acEl=document.getElementById('autoCashout');
      const ac=acEl ? (parseFloat(acEl.value)||2.00) : 2.00;
      if(ac>=1.01&&mult>=ac) cashOut();
    }
    // Update cash out button with live payout
    if(betActive){
      const btn=document.getElementById('cashoutBtn');
      if(btn&&btn.style.display!=='none') btn.textContent='💰 CASH OUT  KES '+(betAmt*mult).toFixed(2);
    }
    checkServerCrash();
    drawGraph();
    animF=requestAnimationFrame(gameLoop);
  }
}

function setMult(t,cr){
  const el=document.getElementById('cMult'); el.textContent=t;
  el.className='canvas-mult'+(cr?' crashed':'');
}

function startRound(syncElapsedMs){
  clearInterval(cdInterval); cancelAnimationFrame(cdAnimF); cancelAnimationFrame(animF);
  // crashAt is set server-side — client uses last known or fallback
  elapsed = syncElapsedMs ? (syncElapsedMs/1000) : 0;
  mult=1.00; lastT=null; serverCrashAt=null; betCancelled=false;
  pAngle=0; flyAway=false; pts.length=0; gState='flying';
  rCv();
  if(audioReady) playTakeoffWhoosh();
  startGhostSpawner();

  // Mark round started on server
  if(roundId){
    fetch('api/round_manager.php',{
      method:'POST',
      headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
      body:JSON.stringify({action:'mark_started',round_id:roundId,csrf:window.GAME_CFG.csrf})
    }).catch(()=>{});
  }

  // Activate queued bet if any
  if(queuedBet>0 && !betActive){
    betAmt=queuedBet; betActive=true; queuedBet=0;
  }
  // Auto-mode: start bet if active
  if(autoActive && !betActive) placeAutoBet();

  document.getElementById('cStatus').textContent='ROUND LIVE — CASH OUT BEFORE CRASH!';
  setMult('1.00×',false);

  if(betActive){
    const co=document.getElementById('cashoutBtn');
    if(co){ co.style.display='block'; co.textContent='💰 CASH OUT  KES '+(betAmt*1.00).toFixed(2); }
  }
  animF=requestAnimationFrame(gameLoop);
}

function doCrash(){
  cancelAnimationFrame(animF);
  crashSound();
  stopGhostSpawner();
  setMult(mult.toFixed(2)+'× CRASHED!',true);
  document.getElementById('cStatus').textContent='💥 CRASHED!';
  resetBtn();
  if(betActive){
    const lostAmt=betAmt;
    betActive=false;
    showMsg('❌ Crashed! Lost KES '+lostAmt,'var(--red)');
    addMyLoss(lostAmt);
    // Record loss on server — deduct from user, credit system fund
    fetch('api/round_manager.php',{
      method:'POST',
      headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
      body:JSON.stringify({action:'record_loss',round_id:roundId,csrf:window.GAME_CFG.csrf})
    }).then(r=>r.json()).then(d=>{
      if(d.success&&d.balance!==undefined){
        window.GAME_CFG.balance=d.balance;
        const b=document.getElementById('balDisplay');
        if(b) b.textContent=parseFloat(d.balance).toFixed(2);
      }
    }).catch(()=>{});
    // Auto-mode continues — will re-bet next round automatically
  }
  document.getElementById('cashoutBtn').style.display='none';
  pts.push(mult); addHistChip(mult);

  fetch('dashboard.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({multiplier:mult,csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(d.success&&d.rounds){
      const strip=document.getElementById('histStrip');
      strip.querySelectorAll('.hchip').forEach(c=>c.remove());
      d.rounds.forEach(m=>{
        const v=parseFloat(m);
        const cl=v<2?'low':(v<5?'mid':(v<20?'high':'mega'));
        const chip=document.createElement('div');
        chip.className='hchip '+cl; chip.textContent=v.toFixed(2)+'×';
        strip.appendChild(chip);
      });
      strip.scrollLeft=strip.scrollWidth;
    }
  }).catch(()=>{});

  // Fly-away animation
  const W=gc.width, H=gc.height;
  const li=pts.length-1;
  flyAway=true; flyX=iX(li,W); flyY=mY(pts[li]||mult,H);
  flyVX=8; flyVY=-6;
  function flyLoop(){
    drawGraph();
    if(flyX<W+120&&flyY>-120) requestAnimationFrame(flyLoop);
    else{ flyAway=false; drawGraph(); }
  }
  requestAnimationFrame(flyLoop);

  setTimeout(()=>{ flyAway=false; gctx.clearRect(0,0,gc.width,gc.height); startCountdown(); },4500);
}

function addHistChip(m){
  const strip=document.getElementById('histStrip');
  const c=m<2?'low':(m<5?'mid':(m<20?'high':'mega'));
  const chip=document.createElement('div'); chip.className='hchip '+c; chip.textContent=m.toFixed(2)+'×';
  strip.appendChild(chip); strip.scrollLeft=strip.scrollWidth;
  const chips=strip.querySelectorAll('.hchip'); if(chips.length>20) chips[0].remove();
}

// ── BET / CANCEL / CASHOUT LOGIC ─────────────────────────────────────────────

// Called when main BET button is clicked
function handleMain(){
  if(gState==='flying'){
    // Round is live — cashout if active bet, else do nothing
    if(betActive) cashOut();
    return;
  }
  if(gState==='countdown'||gState==='waiting'){
    if(betActive){
      cancelBet(); // cancel before round starts
    } else {
      placeBet();
    }
    return;
  }
}

// Place a bet (countdown or waiting phase — also supports next-round queue)
function placeBet(){
  const a=parseFloat(document.getElementById('betAmount').value);
  if(isNaN(a)||a<10){ showMsg('⚠️ Minimum bet is KES 10','var(--red)'); return; }
  if(window.GAME_CFG.balance<=0){
    showMsg('💳 Your balance is zero — please deposit to play','var(--red)');
    openModal('depModal');
    return;
  }
  if(a>window.GAME_CFG.balance){
    const need=(a-window.GAME_CFG.balance).toFixed(2);
    showMsg('💳 Not enough balance. Need KES '+need+' more','var(--red)');
    openModal('depModal');
    return;
  }

  // Guard: roundId must be set before placing — if 0, wait up to 2s
  if(!roundId){
    showMsg('⏳ Waiting for round...','var(--gold)');
    let waited=0;
    const waitForRound=setInterval(()=>{
      waited+=100;
      if(roundId){ clearInterval(waitForRound); placeBet(); }
      else if(waited>=2000){ clearInterval(waitForRound); showMsg('⚠️ No active round — try again','var(--red)'); }
    },100);
    return;
  }

  const targetRound=roundId;

  // Disable button to prevent double-click
  const btn=document.getElementById('mainBtn');
  if(btn){ btn.disabled=true; btn.textContent='Placing...'; }

  fetch('api/place_bet.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({bet:a,round_id:targetRound,csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(btn) btn.disabled=false;
    if(d.success){
      window.GAME_CFG.balance=d.balance;
      const balEl=document.getElementById('balDisplay');
      if(balEl) balEl.textContent=parseFloat(d.balance).toFixed(2);

      if(d.queued){
        // Bet placed for NEXT round — show cancel option
        queuedBet=a;
        if(btn){ btn.className='main-btn'; btn.textContent='CANCEL NEXT'; btn.style.background='rgba(255,193,7,0.2)'; btn.style.color='var(--gold)'; btn.style.border='1px solid var(--gold)'; }
        showMsg('⏳ Bet KES '+a+' queued for next round — click CANCEL NEXT to cancel','var(--gold)');
      } else {
        betAmt=a; betActive=true; betCancelled=false;
        if(btn){ btn.className='main-btn bet'; btn.textContent='CANCEL'; }
        const co=document.getElementById('cashoutBtn');
        if(co){ co.style.display='block'; co.textContent='⏳ WAITING — click to cancel'; }
        showMsg('✅ Bet KES '+a+' placed — waiting for round to start!','var(--green)');
      }
    } else if(d.error==='fund_required'){
      showMsg('💳 '+d.message,'var(--red)');
      openModal('depModal');
    } else {
      showMsg('❌ '+(d.error||'Failed to place bet'),'var(--red)');
    }
  }).catch(err=>{
    if(btn){ btn.disabled=false; btn.className='main-btn bet'; btn.textContent='BET'; }
    console.error('place_bet fetch error:',err);
    showMsg('Network error — check console (F12)','var(--red)');
  });
}

// Auto-mode bet — uses the betAmount input, triggered automatically
function placeAutoBet(){
  if(!autoActive||betActive||queuedBet) return;
  const a=parseFloat(document.getElementById('betAmount').value)||50;
  if(a>window.GAME_CFG.balance){
    autoActive=false; autoRunning=false;
    showMsg('🤖 AUTO stopped — insufficient balance','var(--red)');
    const btn=document.getElementById('modeAuto');
    if(btn){ btn.classList.remove('active'); const dot=btn.querySelector('.mode-dot'); if(dot){dot.style.background='#333';dot.style.boxShadow='none';} }
    return;
  }
  document.getElementById('betAmount').value=a;
  placeBet();
  autoRunning=true;
}

// Cancel an active countdown bet (before round goes live)
function cancelBet(){
  if(!betActive&&!queuedBet) return;
  const targetRound=roundId;
  betCancelled=true;

  fetch('api/place_bet.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({action:'cancel',round_id:targetRound,csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(d.success){
      window.GAME_CFG.balance=d.balance;
      const balEl=document.getElementById('balDisplay');
      if(balEl) balEl.textContent=parseFloat(d.balance).toFixed(2);
      betActive=false; betAmt=0; queuedBet=0; autoRunning=false;
      resetBtn();
      showMsg('✅ Bet cancelled — KES refunded to your balance','var(--green)');
    } else {
      betCancelled=false;
      showMsg('❌ '+(d.error||'Could not cancel'),'var(--red)');
    }
  }).catch(()=>{ betCancelled=false; showMsg('Network error','var(--red)'); });
}

// Cash out — win scenario: user cashed out before crash
function cashOut(){
  if(!betActive||gState!=='flying') return;
  betActive=false;
  const win=(betAmt*mult).toFixed(2);
  resetBtn();
  showMsg('🏆 Cashed out at '+mult.toFixed(2)+'× — Won KES '+win,'var(--gold)');
  addLiveWin(window.GAME_CFG.username,betAmt,mult,win);
  addMyWin(betAmt,mult,win);
  autoRunning=false;

  // Server: credit profit to user, debit from system
  fetch('api/cashout.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({bet:betAmt,multiplier:mult,payout:parseFloat(win),round_id:roundId,csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(d.success&&d.balance!==undefined){
      window.GAME_CFG.balance=d.balance;
      const b=document.getElementById('balDisplay');
      if(b) b.textContent=parseFloat(d.balance).toFixed(2);
    }
  }).catch(()=>{});
}

function resetBtn(){
  const b=document.getElementById('mainBtn');
  b.className='main-btn bet'; b.textContent='BET';
  b.style.background=''; b.style.color=''; b.style.border='';
  b.disabled=false;
  const co=document.getElementById('cashoutBtn');
  if(co) co.style.display='none';
}
function showMsg(m,c){ const e=document.getElementById('betMsg'); e.textContent=m; e.style.color=c; setTimeout(()=>{ if(e.textContent===m){ e.textContent=''; e.style.color=''; }},5000); }

// Called for ALL wins (bots + user) — updates left panel & all-bets feed
function addLiveWin(user,bet,m,pay){
  const avc2=['avc-r','avc-b','avc-g','avc-p','avc-o'];
  const ac=avc2[user.charCodeAt(0)%5];
  const fm=parseFloat(m); const fc=fm<2?'low':(fm<5?'mid':(fm<20?'high':'mega'));
  const fcc={low:'#ff6b6b',mid:'#ffc107',high:'#00e676',mega:'#00d4ff'};
  const masked=user.charAt(0)+user.slice(1,-1).replace(/./g,'*')+user.slice(-1);
  // All-bets feed (inside BETS tab)
  const feed=document.getElementById('allBetsFeed');
  const row=document.createElement('div'); row.className='win-row flash';
  row.innerHTML=`<div class="win-left"><div class="win-av ${ac}">${user[0].toUpperCase()}</div><div><div class="win-name">${masked}</div><div class="win-info">KES ${parseFloat(bet).toFixed(2)} · just now</div></div></div><div class="win-right"><div class="hchip ${fc}" style="color:${fcc[fc]};font-size:.65rem;margin-bottom:3px">${fm.toFixed(2)}×</div><div class="win-payout">KES ${parseFloat(pay).toFixed(2)}</div></div>`;
  feed.insertBefore(row,feed.firstChild);
  const rows=feed.querySelectorAll('.win-row'); if(rows.length>30) rows[rows.length-1].remove();
  // Left side RECENT WINS panel
  const lw=document.getElementById('leftWins');
  const sw=document.createElement('div'); sw.className='sw-card'; sw.style.cssText='--dur:3.8s;--del:0s';
  sw.innerHTML=`<div class="sw-top"><span class="sw-user">${masked}</span><span class="sw-mult hchip ${fc}" style="color:${fcc[fc]};font-size:.62rem">${fm.toFixed(2)}×</span></div><div class="sw-payout">KES ${parseFloat(pay).toFixed(2)}</div><div class="sw-bet">Bet KES ${parseFloat(bet).toFixed(2)}</div>`;
  lw.insertBefore(sw,lw.firstChild);
  const sws=lw.querySelectorAll('.sw-card'); if(sws.length>8) sws[sws.length-1].remove();
}

// Called only for the logged-in user's own WIN — updates MY WINS & LOSSES right panel
function addMyWin(bet,m,pay){
  const myAvc=window.GAME_CFG.avatarClass;
  const myInitial=window.GAME_CFG.avatarLetter;
  const myName=window.GAME_CFG.username;
  const fm=parseFloat(m); const fc=fm<2?'low':(fm<5?'mid':(fm<20?'high':'mega'));
  const fcc={low:'#ff6b6b',mid:'#ffc107',high:'#00e676',mega:'#00d4ff'};
  const now=new Date();
  const t=now.getHours().toString().padStart(2,'0')+':'+now.getMinutes().toString().padStart(2,'0');
  const dateStr=now.getDate()+' '+['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][now.getMonth()]+' · '+t;
  const profit=(parseFloat(pay)-parseFloat(bet)).toFixed(2);
  // Remove empty state if present
  const empty=document.querySelector('.my-bets-empty,.my-bets-ph'); if(empty) empty.remove();
  // Right panel (MY WINS & LOSSES)
  const ticker=document.getElementById('liveTicker');
  const lt=document.createElement('div'); lt.className='lt-row lt-win-row';
  lt.innerHTML=`<div class="lt-avatar ${myAvc}">${myInitial}</div><div><div class="lt-name">${myName}</div><div class="lt-info">✅ cashed out · ${t}</div></div><div class="lt-right"><div class="lt-payout">+KES ${parseFloat(pay).toFixed(2)}</div><div class="lt-mult" style="color:${fcc[fc]}">${fm.toFixed(2)}×</div></div>`;
  ticker.insertBefore(lt,ticker.firstChild);
  const lts=ticker.querySelectorAll('.lt-row'); if(lts.length>15) lts[lts.length-1].remove();
  // MY BETS list (BETS tab)
  const list=document.getElementById('bets-1');
  if(list){
    let bl=list.querySelector('.my-bets-list');
    if(!bl){bl=document.createElement('div');bl.className='my-bets-list';list.appendChild(bl);}
    const card=document.createElement('div'); card.className='mb-row mb-win';
    card.innerHTML=`<div class="mb-left"><div class="mb-result-icon">✅</div><div><div class="mb-label">CASHED OUT</div><div class="mb-time">${dateStr}</div></div></div><div class="mb-mid"><div class="mb-bet">Bet: <strong>KES ${parseFloat(bet).toFixed(2)}</strong></div><span class="hchip ${fc}" style="color:${fcc[fc]};font-size:.58rem">${fm.toFixed(2)}×</span></div><div class="mb-right"><div class="mb-payout mb-payout-win">+KES ${parseFloat(pay).toFixed(2)}</div><div class="mb-profit">profit: KES ${profit}</div></div>`;
    bl.insertBefore(card,bl.firstChild);
    const cards=bl.querySelectorAll('.mb-row'); if(cards.length>30) cards[cards.length-1].remove();
  }
}

// Called only for the logged-in user's own LOSS — updates MY WINS & LOSSES right panel
function addMyLoss(bet){
  const myAvc=window.GAME_CFG.avatarClass;
  const myInitial=window.GAME_CFG.avatarLetter;
  const myName=window.GAME_CFG.username;
  const now=new Date();
  const t=now.getHours().toString().padStart(2,'0')+':'+now.getMinutes().toString().padStart(2,'0');
  const dateStr=now.getDate()+' '+['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][now.getMonth()]+' · '+t;
  // Remove empty state if present
  const empty=document.querySelector('.my-bets-empty,.my-bets-ph'); if(empty) empty.remove();
  // Right panel (MY WINS & LOSSES)
  const ticker=document.getElementById('liveTicker');
  const lt=document.createElement('div'); lt.className='lt-row lt-loss';
  lt.innerHTML=`<div class="lt-avatar ${myAvc}">${myInitial}</div><div><div class="lt-name">${myName}</div><div class="lt-info">💥 crashed · ${t}</div></div><div class="lt-right"><div class="lt-payout lt-lost">-KES ${parseFloat(bet).toFixed(2)}</div><div class="lt-mult" style="color:#ff4444">💥 0.00×</div></div>`;
  ticker.insertBefore(lt,ticker.firstChild);
  const lts=ticker.querySelectorAll('.lt-row'); if(lts.length>15) lts[lts.length-1].remove();
  // MY BETS list (BETS tab)
  const list=document.getElementById('bets-1');
  if(list){
    let bl=list.querySelector('.my-bets-list');
    if(!bl){bl=document.createElement('div');bl.className='my-bets-list';list.appendChild(bl);}
    const card=document.createElement('div'); card.className='mb-row mb-loss';
    card.innerHTML=`<div class="mb-left"><div class="mb-result-icon">💥</div><div><div class="mb-label">CRASHED</div><div class="mb-time">${dateStr}</div></div></div><div class="mb-mid"><div class="mb-bet">Bet: <strong>KES ${parseFloat(bet).toFixed(2)}</strong></div></div><div class="mb-right"><div class="mb-payout mb-payout-loss">-KES ${parseFloat(bet).toFixed(2)}</div></div>`;
    bl.insertBefore(card,bl.firstChild);
    const cards=bl.querySelectorAll('.mb-row'); if(cards.length>30) cards[cards.length-1].remove();
  }
}

// Bot-only loss — does NOT go to right panel (user doesn't care about bot crashes)
function addLiveLoss(user,bet){ /* bot crash — suppress from user's panel */ }

// Wait for full layout render before starting game
function launchGame(){
  rCv();
  if(gc.width<10||gc.height<10){
    setTimeout(launchGame,100); return;
  }

  // Ask server what phase the game is in — sync on refresh
  fetch('api/round_manager.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({action:'get_state',csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    if(!d.success){ startCountdown(); return; }

    if(d.phase==='flying'){
      // Game is mid-flight — sync elapsed time and join
      roundId=d.round_id;
      crashAt=999; // server will tell us actual crash via check_crash
      elapsed=d.elapsed_ms/1000;
      mult=parseFloat(Math.exp(elapsed*0.0866).toFixed(2));
      pts.length=0; pts.push(mult);
      gState='flying'; lastT=null; flyAway=false;
      rCv();
      if(audioReady) startAirRush();
      document.getElementById('cStatus').textContent='ROUND LIVE — CASH OUT BEFORE CRASH!';
      setMult(mult.toFixed(2)+'×',false);

      // Restore user's bet if they had one
      if(d.my_bet){
        betAmt=d.my_bet; betActive=true;
        const co=document.getElementById('cashoutBtn');
        if(co){ co.style.display='block'; co.textContent='💰 CASH OUT  KES '+(betAmt*mult).toFixed(2); }
        showMsg('♻️ Reconnected — you have KES '+betAmt+' active!','var(--gold)');
      }
      animF=requestAnimationFrame(gameLoop);

    } else if(d.phase==='countdown'){
      roundId=d.round_id;
      const remMs=d.cd_remaining_ms||5000;
      cdSec=Math.max(1,Math.ceil(remMs/1000));
      // Restore user's bet if they had one in this countdown
      if(d.my_bet){
        betAmt=d.my_bet; betActive=true;
        const btn=document.getElementById('mainBtn');
        if(btn){ btn.className='main-btn bet'; btn.textContent='CANCEL'; }
        const co=document.getElementById('cashoutBtn');
        if(co){ co.style.display='block'; co.textContent='⏳ WAITING — click to cancel'; }
      }
      // Auto-mode: if was active in session, restore state
      startCountdownWithRemaining(remMs);

    } else {
      // waiting — start fresh countdown
      startCountdown();
    }
  }).catch(()=>{ startCountdown(); });
}

function startCountdownWithRemaining(remMs){
  // Join an in-progress countdown
  gState='countdown';
  clearInterval(cdInterval); cancelAnimationFrame(cdAnimF);
  setMult('',false);
  document.getElementById('cStatus').textContent='PLACE YOUR BETS';
  pts.length=0; flyAway=false; elapsed=0;
  rCv();
  startCountdownBetting();

  // Start draw loop at the right second
  (function drawCd(){
    if(gState!=='countdown') return;
    const W=gc.width, H=gc.height;
    if(W<10||H<10){ cdAnimF=requestAnimationFrame(drawCd); return; }
    gctx.clearRect(0,0,W,H);
    gctx.strokeStyle='rgba(255,255,255,0.03)'; gctx.lineWidth=1;
    for(let i=1;i<5;i++){
      gctx.beginPath(); gctx.moveTo(0,H*i/5); gctx.lineTo(W,H*i/5); gctx.stroke();
      gctx.beginPath(); gctx.moveTo(W*i/5,0); gctx.lineTo(W*i/5,H); gctx.stroke();
    }
    const bx=W*0.15, by=H*0.72+Math.sin(Date.now()/300)*6;
    drawPlane(bx,by,-0.12);
    const cx=W/2, cy=H/2-10;
    const R=Math.min(W,H)*0.14;
    const frac=cdSec/5;
    gctx.strokeStyle='rgba(255,255,255,0.08)'; gctx.lineWidth=4;
    gctx.beginPath(); gctx.arc(cx,cy,R,0,Math.PI*2); gctx.stroke();
    gctx.strokeStyle='#e8192c'; gctx.lineWidth=4; gctx.lineCap='round';
    gctx.beginPath(); gctx.arc(cx,cy,R,-Math.PI/2,-Math.PI/2+frac*Math.PI*2); gctx.stroke();
    gctx.textAlign='center'; gctx.textBaseline='middle';
    gctx.font='700 '+Math.floor(Math.min(W,H)*0.038)+'px monospace';
    gctx.fillStyle='rgba(255,255,255,0.3)';
    gctx.fillText('NEXT ROUND IN',cx,cy-R-18);
    const fontSize=Math.floor(R*1.4);
    gctx.font='900 '+fontSize+'px monospace';
    gctx.fillStyle='#fff'; gctx.shadowColor='#e8192c'; gctx.shadowBlur=30;
    gctx.fillText(cdSec,cx,cy+2); gctx.shadowBlur=0;
    gctx.font='600 '+Math.floor(Math.min(W,H)*0.033)+'px monospace';
    gctx.fillStyle='rgba(0,230,118,0.8)';
    gctx.fillText('💰 PLACE YOUR BETS',cx,cy+R+20);
    cdAnimF=requestAnimationFrame(drawCd);
  })();

  // Tick down from current remaining
  cdSec=Math.max(1,Math.ceil(remMs/1000));
  cdInterval=setInterval(()=>{
    cdSec--;
    if(cdSec<=0){ clearInterval(cdInterval); cancelAnimationFrame(cdAnimF); startRound(0); }
  },1000);
}

// Restore auto mode from sessionStorage (survives refresh, not logout)
(function restoreAutoMode(){
  try {
    if(sessionStorage.getItem('aviator_auto')==='1'){
      autoActive=true;
      const btn=document.getElementById('modeAuto');
      if(btn){
        btn.classList.add('active');
        const dot=btn.querySelector('.mode-dot');
        if(dot){ dot.style.background='#00e676'; dot.style.boxShadow='0 0 6px #00e676'; }
      }
    }
  } catch(e){}
})();

// sessionStorage save is handled inside setMode directly

window.addEventListener('load',()=>{ setTimeout(launchGame,150); });

// ── Generate background stars ──────────────────────────────────────────
(function(){
  const sc = document.getElementById('stars');
  if(!sc) return;
  for(let i=0;i<130;i++){
    const s = document.createElement('div');
    s.className = 'star';
    const sz = Math.random()*2.2+0.4;
    s.style.cssText = `width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;
    sc.appendChild(s);
  }
})();
// ══════════════════════════════════════════════════════
// BOT SYSTEM — Realistic Kenyan players with personalities
// ══════════════════════════════════════════════════════
const BOTS=[
  {n:'J***o',       a:'avc-r', bmin:50,   bmax:200,  type:'mid'},
  {n:'A***i',       a:'avc-b', bmin:100,  bmax:500,  type:'safe'},
  {n:'M***a',       a:'avc-g', bmin:200,  bmax:1000, type:'risky'},
  {n:'D***s',       a:'avc-p', bmin:500,  bmax:2000, type:'whale'},
  {n:'F***h',       a:'avc-o', bmin:50,   bmax:150,  type:'safe'},
  {n:'K***u',       a:'avc-r', bmin:100,  bmax:300,  type:'mid'},
  {n:'P***r',       a:'avc-b', bmin:300,  bmax:1500, type:'risky'},
  {n:'N***i',       a:'avc-g', bmin:50,   bmax:100,  type:'safe'},
  {n:'B***o',       a:'avc-p', bmin:1000, bmax:5000, type:'whale'},
  {n:'G***y',       a:'avc-o', bmin:200,  bmax:800,  type:'mid'},
  {n:'S***a',       a:'avc-r', bmin:100,  bmax:400,  type:'mid'},
  {n:'T***k',       a:'avc-b', bmin:50,   bmax:200,  type:'safe'},
  {n:'W***n',       a:'avc-g', bmin:500,  bmax:3000, type:'whale'},
  {n:'C***z',       a:'avc-p', bmin:150,  bmax:600,  type:'risky'},
  {n:'H***w',       a:'avc-o', bmin:200,  bmax:1000, type:'risky'},
  {n:'L***i',       a:'avc-r', bmin:50,   bmax:150,  type:'safe'},
  {n:'R***l',       a:'avc-b', bmin:300,  bmax:2000, type:'whale'},
  {n:'V***m',       a:'avc-g', bmin:100,  bmax:500,  type:'mid'},
  {n:'Wanjiru***',  a:'avc-r', bmin:100,  bmax:500,  type:'mid'},
  {n:'Omondi***',   a:'avc-b', bmin:200,  bmax:1000, type:'risky'},
  {n:'Kamau***',    a:'avc-g', bmin:500,  bmax:5000, type:'whale'},
  {n:'Achieng***',  a:'avc-p', bmin:50,   bmax:200,  type:'safe'},
  {n:'Mutua***',    a:'avc-o', bmin:100,  bmax:800,  type:'mid'},
  {n:'Njeri***',    a:'avc-r', bmin:50,   bmax:300,  type:'safe'},
  {n:'Otieno***',   a:'avc-b', bmin:200,  bmax:2000, type:'risky'},
];

// Multiplier bots cash out at, based on personality
function botWinMult(type){
  let m;
  if(type==='safe')       m=1.2+Math.random()*0.8;
  else if(type==='mid')   m=1.5+Math.random()*1.5;
  else if(type==='risky') m=2.0+Math.random()*4.0;
  else                    m=1.5+Math.random()*8.5;
  return parseFloat(m.toFixed(2));
}
function botLoseMult(type){
  let m;
  if(type==='safe')       m=2.5+Math.random()*3.0;
  else if(type==='mid')   m=3.0+Math.random()*5.0;
  else if(type==='risky') m=5.0+Math.random()*10.0;
  else                    m=8.0+Math.random()*20.0;
  return parseFloat(m.toFixed(2));
}
function botBet(b){ return Math.max(b.bmin, Math.round((b.bmin+Math.random()*(b.bmax-b.bmin))/50)*50); }

// Active bot bets this round — set when round starts
let activeBotBets=[];
function seedBotBets(){
  activeBotBets=[];
  const count=4+Math.floor(Math.random()*6); // 4–9 bots per round
  const shuffled=[...BOTS].sort(()=>Math.random()-0.5).slice(0,count);
  const half=Math.floor(count/2);
  const winSlots=new Set();
  while(winSlots.size<half){ winSlots.add(Math.floor(Math.random()*count)); }
  shuffled.forEach((b,i)=>{
    const willWin=winSlots.has(i);
    activeBotBets.push({
      bot:b,
      bet:botBet(b),
      cashAt:willWin ? botWinMult(b.type) : botLoseMult(b.type),
      willWin,
      cashed:false
    });
  });
  renderBotBets();
}
function renderBotBets(){
  // Show bots as "active bets" in the bets panel if element exists
  const feed=document.getElementById('allBetsFeed');
  if(!feed) return;
  // Remove old bot-row entries
  feed.querySelectorAll('.bot-active-row').forEach(r=>r.remove());
  const avcColor={r:'#e8192c',b:'#2196f3',g:'#00e676',p:'#9c27b0',o:'#ff9800'};
  activeBotBets.slice(0,6).forEach(ab=>{
    if(ab.cashed) return;
    const row=document.createElement('div');
    row.className='win-row bot-active-row';
    row.style.cssText='opacity:0.7;border-left:2px solid rgba(232,25,44,0.3)';
    row.innerHTML=`<div class="win-left"><div class="win-av ${ab.bot.a}">${ab.bot.n[0]}</div><div><div class="win-name">${ab.bot.n}</div><div class="win-info">KES ${ab.bet} · betting now</div></div></div><div class="win-right"><div style="font-size:.62rem;color:rgba(255,255,255,.3);font-family:var(--font-mono)">🔴 LIVE</div></div>`;
    feed.insertBefore(row,feed.firstChild);
  });
}

// ── BOT ACTIVITY ENGINE ──────────────────────────────────────────────
// Each bot gets a card that: BETTING (countdown) → FLYING 1.00x (round start) → WIN/LOSS (cashout/crash)

let ghostInterval=null;
let cdBetTimers=[];

// Called when countdown starts — seed bots and show them placing bets one by one
function startCountdownBetting(){
  cdBetTimers.forEach(t=>clearTimeout(t)); cdBetTimers=[];
  seedBotBets();
  const show=activeBotBets.slice(0,Math.min(activeBotBets.length,9));
  show.forEach((ab,i)=>{
    const delay=200+(i*350)+Math.random()*250;
    const t=setTimeout(()=>{
      if(gState!=='countdown') return;
      showBotBetting(ab);
    },delay);
    cdBetTimers.push(t);
  });
}

// Show a bot card in BETTING state
function showBotBetting(ab){
  const lw=document.getElementById('leftWins'); if(!lw) return;
  // Remove duplicate
  const old=lw.querySelector(`[data-bot="${ab.bot.n}"]`); if(old) old.remove();
  const card=document.createElement('div');
  card.className='sw-card sw-betting'; card.dataset.bot=ab.bot.n;
  card.innerHTML=`
    <div class="sw-top">
      <span class="sw-user">${ab.bot.n}</span>
      <span class="sw-badge-bet">🔴 BETTING</span>
    </div>
    <div class="sw-amount">KES ${parseFloat(ab.bet).toFixed(2)}</div>
    <div class="sw-status">waiting for round...</div>`;
  lw.insertBefore(card,lw.firstChild);
  const all=lw.querySelectorAll('.sw-card'); if(all.length>9) all[all.length-1].remove();
}

// Called when round goes live — transition all betting cards to "flying" state
function transitionBetsToFlying(){
  const lw=document.getElementById('leftWins'); if(!lw) return;
  lw.querySelectorAll('.sw-betting').forEach(card=>{
    card.classList.remove('sw-betting');
    card.classList.add('sw-flying');
    const statusEl=card.querySelector('.sw-status');
    const badgeEl=card.querySelector('.sw-badge-bet');
    if(statusEl) statusEl.textContent='flying... 1.00×';
    if(badgeEl){ badgeEl.className='sw-badge-fly'; badgeEl.textContent='✈️ IN FLIGHT'; }
  });
}

// Update flying cards with current multiplier (called in game loop)
function updateFlyingCards(){
  document.querySelectorAll('.sw-flying').forEach(card=>{
    const statusEl=card.querySelector('.sw-status');
    if(statusEl) statusEl.textContent=`flying... ${mult.toFixed(2)}×`;
  });
}

// Bot cashed out — morph its card from flying → WIN
function botWinCard(ab, pay){
  const lw=document.getElementById('leftWins'); if(!lw) return;
  const fc=ab.cashAt<2?'low':(ab.cashAt<5?'mid':(ab.cashAt<20?'high':'mega'));
  const fcc={low:'#ff6b6b',mid:'#ffc107',high:'#00e676',mega:'#00d4ff'};
  const card=lw.querySelector(`[data-bot="${ab.bot.n}"]`);
  if(card){
    // Morph existing card
    card.classList.remove('sw-flying','sw-betting');
    card.classList.add('sw-won');
    card.innerHTML=`
      <div class="sw-top">
        <span class="sw-user">${ab.bot.n}</span>
        <span class="hchip ${fc}" style="color:${fcc[fc]};font-size:.62rem">${ab.cashAt.toFixed(2)}×</span>
      </div>
      <div class="sw-payout sw-win-flash">KES ${parseFloat(pay).toFixed(2)}</div>
      <div class="sw-bet">Bet KES ${parseFloat(ab.bet).toFixed(2)}</div>`;
  } else {
    // No existing card — create win card directly
    const newCard=document.createElement('div');
    newCard.className='sw-card sw-won'; newCard.dataset.bot=ab.bot.n;
    newCard.innerHTML=`
      <div class="sw-top">
        <span class="sw-user">${ab.bot.n}</span>
        <span class="hchip ${fc}" style="color:${fcc[fc]};font-size:.62rem">${ab.cashAt.toFixed(2)}×</span>
      </div>
      <div class="sw-payout sw-win-flash">KES ${parseFloat(pay).toFixed(2)}</div>
      <div class="sw-bet">Bet KES ${parseFloat(ab.bet).toFixed(2)}</div>`;
    lw.insertBefore(newCard,lw.firstChild);
    const all=lw.querySelectorAll('.sw-card'); if(all.length>9) all[all.length-1].remove();
  }
}

// Bot crashed — morph card to LOSS state
function botLossCard(ab){
  const lw=document.getElementById('leftWins'); if(!lw) return;
  const card=lw.querySelector(`[data-bot="${ab.bot.n}"]`);
  if(card){
    card.classList.remove('sw-flying','sw-betting');
    card.classList.add('sw-lost');
    card.innerHTML=`
      <div class="sw-top">
        <span class="sw-user">${ab.bot.n}</span>
        <span class="sw-badge-loss">💥 CRASHED</span>
      </div>
      <div class="sw-payout" style="color:var(--red);font-size:.75rem">-KES ${parseFloat(ab.bet).toFixed(2)}</div>
      <div class="sw-bet">Bet KES ${parseFloat(ab.bet).toFixed(2)}</div>`;
    // Fade out loss cards after 3s
    setTimeout(()=>{ card.style.transition='opacity 0.6s'; card.style.opacity='0.3'; },3000);
  }
}

// Called every game frame — check if any bot should cash out
function tickBotCashouts(){
  if(gState!=='flying') return;
  updateFlyingCards();
  activeBotBets.forEach(ab=>{
    if(ab.cashed) return;
    if(!ab.willWin) return;
    if(mult>=ab.cashAt){
      ab.cashed=true;
      const pay=(ab.bet*ab.cashAt).toFixed(2);
      botWinCard(ab, pay);       // morph card to WIN
      addLiveWin(ab.bot.n, ab.bet, ab.cashAt, pay); // update all-bets feed
      winDing();
    }
  });
}

function startGhostSpawner(){
  clearInterval(ghostInterval);
  if(!activeBotBets.length) seedBotBets();
  transitionBetsToFlying(); // betting cards → flying state
  ghostInterval=setInterval(()=>{ tickBotCashouts(); }, 150);
}
function stopGhostSpawner(){
  clearInterval(ghostInterval);
  // Any uncashed bots — show as losses
  activeBotBets.forEach(ab=>{ if(!ab.cashed) botLossCard(ab); });
  activeBotBets=[];
}


// ══ WITHDRAW ══════════════════════════════════════
let wMethod='mpesa';
function setMethod(m){
  wMethod=m;
  document.getElementById('wMpesa').classList.toggle('active',m==='mpesa');
  document.getElementById('wAirtel').classList.toggle('active',m==='airtel');
}
function openWithdrawPanel(){
  document.getElementById('withdrawPanel').style.display='block';
  // scroll into view
  document.getElementById('withdrawPanel').scrollIntoView({behavior:'smooth',block:'start'});
}

// Live fee preview
const wAmtInput=document.getElementById('wAmount');
const wFeeDiv=document.getElementById('wFeePreview');
if(wAmtInput && wFeeDiv){
  wAmtInput.addEventListener('input',()=>{
    const a=parseFloat(wAmtInput.value)||0;
    if(a<=0){ wFeeDiv.textContent=''; return; }
    // Tiered platform fee based on withdrawal amount
    let feePct=0;
    if(a>101 && a<500)        feePct=9.96;
    else if(a>=500 && a<1000) feePct=10;
    else if(a>=1000)          feePct=13;
    if(feePct>0){
      const fee=(a*feePct/100).toFixed(2);
      const net=(a-fee).toFixed(2);
      wFeeDiv.textContent=`Fee: KES ${fee} (${feePct}%) → You receive: KES ${net}`;
      wFeeDiv.style.color='rgba(255,193,7,0.85)';
    } else {
      wFeeDiv.textContent='✅ No fee on amounts up to KES 101';
      wFeeDiv.style.color='rgba(0,230,118,0.85)';
    }
  });
}

function doWithdraw(){
  const amount=parseFloat(document.getElementById('wAmount').value);
  const phone=document.getElementById('wPhone').value.trim();
  const btn=document.getElementById('wBtn');
  const msg=document.getElementById('wMsg');
  if(!amount||amount<10){ msg.style.color='var(--red)'; msg.textContent='⚠️ Minimum withdrawal is KES 10'; return; }
  if(!phone){ msg.style.color='var(--red)'; msg.textContent='⚠️ Phone number required'; return; }
  btn.disabled=true; btn.textContent='Processing...'; msg.textContent='';
  fetch('api/withdraw.php',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({amount,phone,method:wMethod,csrf:window.GAME_CFG.csrf})
  }).then(r=>r.json()).then(d=>{
    btn.disabled=false; btn.textContent='💸 WITHDRAW NOW';
    if(d.success){
      msg.style.color='var(--green)';
      msg.textContent='✅ '+d.message;
      document.getElementById('wAmount').value='';
      const feeNote=d.fee>0?` (${d.fee_pct}% fee KES ${d.fee} deducted)`:'';
      // Update displayed balance
      const balEl=document.getElementById('balDisplay')||document.getElementById('walBalDisplay');
      if(balEl){ const cur=parseFloat(balEl.textContent.replace(/,/g,''))||0; balEl.textContent=Math.max(0,cur-parseFloat(document.getElementById('wAmount').value||amount)).toFixed(2); }
      setTimeout(()=>location.reload(),3000);
    } else {
      msg.style.color='var(--red)';
      msg.textContent='❌ '+(d.error||'Withdrawal failed');
    }
  }).catch(()=>{ btn.disabled=false; btn.textContent='💸 WITHDRAW NOW'; msg.style.color='var(--red)'; msg.textContent='Network error. Try again.'; });
}

// ══ DEPOSIT ══════════════════════════════════════
function submitDeposit(){
  const ph=document.getElementById('depPhone').value.trim();
  const am=parseFloat(document.getElementById('depAmt').value);
  let ok=true;
  document.getElementById('errPhone').classList.remove('show');
  document.getElementById('errAmt').classList.remove('show');
  if(!/^\+?[0-9]{9,15}$/.test(ph.replace(/[\s\-()]/g,''))){ document.getElementById('errPhone').classList.add('show'); ok=false; }
  if(isNaN(am)||am<window.GAME_CFG.minDeposit){ document.getElementById('errAmt').classList.add('show'); ok=false; }
  if(!ok) return;
  document.getElementById('depForm').style.display='none';
  document.getElementById('depProc').style.display='block';
  fetch('api/deposit.php',{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({phone:ph,amount:am,csrf:window.GAME_CFG.csrf})})
  .then(r=>r.json()).then(d=>{
    setTimeout(()=>{ closeModal('depModal'); document.getElementById('depForm').style.display='block'; document.getElementById('depProc').style.display='none';
      if(d.success){ alert('✅ Deposit of KES '+am+' successful!'); location.reload(); }
      else alert('❌ Deposit failed: '+(d.error||'Unknown error'));
    },3500);
  }).catch(()=>{ closeModal('depModal'); alert('Network error. Please try again.'); });
}