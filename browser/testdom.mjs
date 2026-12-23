import {JSDOM,VirtualConsole} from 'jsdom';
import * as fs from 'node:fs';
import {strict as assert} from 'node:assert';
import 'fake-indexeddb/auto';
import vm from 'node:vm';
import {createHash} from 'node:crypto';
import {setTimeout as yieldLoop} from 'node:timers/promises';
const root='./dist/';
const errors=[];
let downloaded, count=0, vmReply, browser;
const hostFiles=new Set();
class Runtime {
    constructor(url) {
        const worker=this;
        this.ready=fetch(url).then(r=>r.text()).then(src=>{
            const globals={postMessage:msg=>{worker.onmessage({data:structuredClone(msg)})},
                console,setTimeout,clearTimeout,setInterval,clearInterval,performance,fetch:async()=>{ throw Error('unexpected connection');},
                XMLHttpRequest:class {},crypto, URL, URLSearchParams, TextEncoder, TextDecoder, TextDecoderStream, TextEncoderStream, DecompressionStream, CompressionStream,
                navigator:{},WorkerGlobalScope:class {},Worker:class {},location:{href:url},Blob,File,FormData,Response,Request,Headers,ReadableStream,WritableStream,TransformStream,
                indexedDB,atob,btoa,queueMicrotask,structuredClone,Event,EventTarget,CustomEvent,AbortController,AbortSignal,MessageChannel,MessageEvent,DOMException,Uint8Array,ArrayBuffer,DataView
            };
            this.scope=vm.createContext(globals,{codeGeneration:{strings:false,wasm:true}});
            vm.runInContext('self=globalThis; self.importScripts=()=>{throw new Error("no external dependencies")};',this.scope);
            vm.runInContext(src,this.scope);
        }).catch(e=>{errors.push(e); console.log('worker error',e.message);this.onerror?.();});
    }
    postMessage(data){ this.ready.then(()=>this.scope.onmessage({data:structuredClone(data)})); }
}
async function waitFor(check,what,timeout=15000){
    const start=Date.now();
    while(!check()){
        if(Date.now()-start>timeout||errors.length)throw Error("Failed "+what+" "+browser.window.document.body.innerText?.slice(0,120)+" "+browser.window.document.querySelector("h1")?.textContent+' '+errors[0]);
        await yieldLoop(30);
    }
    console.log(++count,'ok',what);
}
async function start(local){
    hostFiles.clear();
    const input=fs.readFileSync(local?'Dosemark.html':root+'index.html','utf8');
    const script=input.match(/<script>([\s\S]+?)<\/script>/)[1];
    assert(input.includes("'sha256-"+createHash('sha256').update(script).digest('base64')+"'"));
    const virtualConsole=new VirtualConsole();
    virtualConsole.on('jsdomError',e=>{errors.push(e);console.log('unexpected DOM error',e.message);});
    browser=new JSDOM(input,{
        url:local?'file:///Downloads/Dosemark.html':'https://demo.example.org/',
        virtualConsole,runScripts:'outside-only',pretendToBeVisual:true
    });
    const w=browser.window;
    Object.assign(w,{Worker:Runtime,crypto,Blob,Response,DecompressionStream,TextDecoder,TextEncoder,scrollTo:()=>{},fetch:async url=>{
        if (local||!/^\.\/(?:index\.html|[a-z]+\.bin)$/.test(url))throw new Error('Unexpected request '+url);
        hostFiles.add(url);
        return new Response(fs.readFileSync(root+url));
    }});
    w.reportError=e=>{console.log('Failure',e.message,e.stack?.slice(-440));errors.push(e);};
    w.URL.createObjectURL=URL.createObjectURL;
    w.URL.revokeObjectURL=URL.revokeObjectURL;
    w.HTMLElement.prototype.scrollIntoView=()=>{};
    w.HTMLDialogElement.prototype.showModal=function(){this.open=true};
    w.HTMLDialogElement.prototype.close=function(){this.open=false;this.dispatchEvent(new w.Event('close'));};
    const old=w.HTMLAnchorElement.prototype.click;
    w.HTMLAnchorElement.prototype.click=function(){
        if(this.href.startsWith('blob:')){downloaded=fetch(this.href).then(r=>r.arrayBuffer());return;}
        old.call(this);
    }
    // Unit-test page rendering against the in-memory worker and IndexedDB.
    w.eval(script);
    await waitFor(()=>w.document.querySelector('.hero'),(local?'Downloaded file':'Web demo')+' loads from its packaged resources',12000);
    return w;
}
const sel=(s,d=browser.window.document)=>d.querySelector(s);
const has=s=>browser.window.document.body.textContent.includes(s);
const click=s=>{assert.ok(sel(s),s);sel(s).click()};
const type=(s,v)=>{const el=sel(s);el.value=v;el.dispatchEvent(new browser.window.Event('change',{bubbles:true}));};
const current=()=>browser.window.document.querySelector('main').innerHTML;
const step=async(s,where)=>{const b=browser.window.document.body;click(s);await waitFor(()=>b!==browser.window.document.body,where);};
let w=await start(false);
assert.equal(hostFiles.size,2);
assert(sel('.hero').textContent.includes('NV-2841'));assert(!has('Storage is unavailable'));
assert.equal(sel('#main').querySelectorAll('[data-item]:not([hidden])').length,6);
assert(!current().includes('src="undefined"'));
click('[data-filter="attention"]');
assert.equal(sel('#main').querySelectorAll('[data-item]:not([hidden])').length,2);
click('[data-filter="current"]');
await step('.hero a','Opens recall for NV-2841');
type('#compare [name=compare]','NV-3012');click('#compare button.primary');
if(!sel('#compare output').textContent.includes('Different batch'))sel('#compare').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
assert(sel('#compare output').textContent.includes('Different batch'));
type('#compare [name=compare]','NV-2841');sel('#compare').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
assert(sel('#compare output').textContent.includes('Batch matches'));
await step('.brand','Returns to home');
click('[data-add]');assert(sel('#add').open);
type('#packet-form [name=product]','1');
type('#packet-form [name=batch]','DEMO-900');
type('#packet-form [name=qty]','3');
assert(sel('#packet-form [name=mark]:checked'));
await step('#packet-form button.primary','Saves a 3-unit strip and opens its assigned mark');
assert(has('DEMO-900'));
await step('nav a[href="#?page=purchases"]','Opens purchases');assert(has('DEMO-900'));
click('.demo-switch');await step('button[name=role][value=cedar]','Switches to pharmacy');assert(has('Record a sale'));
click('.demo-switch');await step('button[name=role][value=customer]','Switches back to customer');
click('.demo-switch');await step('button[name=role][value=editor]','Opens notice editor');
type('main [name=product]','2');
type('main [name=batch]','VL-9253');
type('main [name=reason]','Fictional classroom notice for historical purchases');
await step('main form .primary','Saves draft for a finished purchase');assert(has('Draft submitted.'));
click('.demo-switch');await step('button[name=role][value=reviewer]','Opens the reviewer desk');
click('main [name=confirm]');
await step('main form .primary','Publishes historical demo recall');assert(has('Notice updated.'));
click('.demo-switch');await step('button[name=role][value=customer]','Returns to same customer workspace');
await step('nav a[href="#?page=alerts"]','Shows earlier and current notices in the inbox');
assert(has('VL-9253') && has('NV-2841') && !sel('main').textContent.includes('NV-3012'));
await step('.event','Opens past purchase notice');assert(has('Finished') || has('finished'));
click('.offline');
await waitFor(()=>Boolean(downloaded),'Creates a downloadable offline file');
assert.deepEqual(Buffer.from(await downloaded),fs.readFileSync('Dosemark.html'));
console.log('Generated and packaged offline files match byte-for-byte');
w.close();
w=await start(false);
await step('nav a[href="#?page=purchases"]','Reopens prior purchases after reload');
assert(has('DEMO-900'));
console.log('Session persistence verified.');
w.close();
indexedDB=new (indexedDB.constructor)();
w=await start(true);
assert.equal(hostFiles.size,0);assert(!sel('.offline'));
await step('.hero a','Offline opens batch details without network access');
assert(has('NV-2841'));
await step('nav a[href="#?page=purchases"]','Offline opens purchases without any hosted data');
assert(!has('DEMO-900'));
w.close();
console.log('All DOM and persistence checks passed.');
process.exit(0);
