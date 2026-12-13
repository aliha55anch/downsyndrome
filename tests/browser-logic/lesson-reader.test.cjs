const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync('public/assets/js/lesson-reader.js', 'utf8');
function setup({mobile = false, preference = null, blocked = false} = {}) {
    const listeners = {}, clicks = {}, attributes = {}, classes = new Set();
    const local = new Map(preference === null ? [] : [['downstream:lesson-outline', preference]]), session = new Map();
    const storage = map => ({getItem: key => {if(blocked) throw Error(); return map.get(key) ?? null;}, setItem: (key,value) => {if(blocked) throw Error(); map.set(key,value);}});
    const reader = {dataset:{readingKey:'1:2:3:4:5'},classList:{toggle:(key,on) => on ? classes.add(key) : classes.delete(key)}};
    const outline = {hidden:false}, toggle = {hidden:true,setAttribute:(key,value)=>attributes[key]=value,addEventListener:(key,fn)=>clicks[key]=fn};
    let scrolled;
    const window = {localStorage:storage(local), sessionStorage:storage(session), matchMedia:()=>({matches:mobile}), scrollY:480, scrollTo:(x,y)=>scrolled=y, addEventListener:(key,fn)=>listeners[key]=fn};
    vm.runInNewContext(source,{window,document:{querySelector:selector=>selector==='[data-lesson-reader]' ? reader : toggle,getElementById:()=>outline},requestAnimationFrame:fn=>fn()});
    return {outline,toggle,attributes,classes,local,session,listeners,clicks,getScroll:()=>scrolled};
}
test('outline toggle expands content and persists accessible preference',()=>{
    const s=setup(); assert.equal(s.outline.hidden,false); s.clicks.click();
    assert.equal(s.outline.hidden,true); assert.equal(s.attributes['aria-expanded'],'false');
    assert.equal(s.classes.has('is-outline-hidden'),true); assert.equal(s.local.get('downstream:lesson-outline'),'false');
    s.clicks.click(); assert.equal(s.toggle.textContent,'Hide outline');
});
test('mobile starts with content expanded and respects saved choice',()=>{
    assert.equal(setup({mobile:true}).outline.hidden,true);
    assert.equal(setup({mobile:true,preference:'true'}).outline.hidden,false);
});
test('section position restores without overriding browser history snapshots',()=>{
    const s=setup(); s.listeners.pagehide(); s.listeners.pageshow({persisted:true}); assert.equal(s.getScroll(),undefined);
    s.listeners.pageshow({persisted:false}); assert.equal(s.getScroll(),480);
});
test('blocked browser storage does not break outline navigation',()=>{
    const s=setup({blocked:true}); s.clicks.click(); s.listeners.pagehide(); s.listeners.pageshow({persisted:false}); assert.equal(s.outline.hidden,true);
});
