import { performance } from 'node:perf_hooks';
const base = process.argv[2] || 'http://127.0.0.1:8000';
if (!['127.0.0.1','localhost'].includes(new URL(base).hostname)) throw Error('Local test server only');
const paths=['/','/doctors','/activities','/login','/register','/appointments','/api/health','/about'];
const timings=[], failures=[];let index=0;const started=performance.now();
await Promise.all(Array.from({length:8},async()=>{
 while(index<120){const id=index++, path=paths[id%paths.length], start=performance.now();
 try {const r=await fetch(base+path,{signal:AbortSignal.timeout(20000)});await r.arrayBuffer();if(!r.ok) failures.push({path,status:r.status});}
 catch(e){failures.push({path,error:e.name});}
 timings.push(performance.now()-start);
 }
}));
timings.sort((a,b)=>a-b);
console.log(JSON.stringify({requests:timings.length,concurrency:8,seconds:+((performance.now()-started)/1000).toFixed(2),p50Ms:Math.round(timings[59]),p95Ms:Math.round(timings[113]),maxMs:Math.round(timings.at(-1)),failures},null,2));
if(failures.length)process.exitCode=1;
