const test=require('node:test'),assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
test('a hanging chatbot request times out and releases its controls',async()=>{
 const callbacks={},timeouts=new Map(),bubbles=[];let next=0;
 const el=()=>({style:{},hidden:false,disabled:false,value:'What is Down syndrome?',appendChild(x){(this.children??=[]).push(x);},addEventListener(name,fn){this.events??={};this.events[name]=fn;},setAttribute(){},focus(){}});
 const selectors=['panel','open','messages','form','input','send','typing','close','minimize'];
 const nodes=Object.fromEntries(selectors.map(x=>['[data-chat-'+x+']',el()]));
 nodes['[data-chat-messages]'].appendChild=x=>bubbles.push(x);
 const root={dataset:{endpoint:'/support-chatbot/message'},querySelector:s=>nodes[s]};
 vm.runInNewContext(fs.readFileSync('public/assets/js/support-chatbot.js','utf8'),{
 document:{querySelectorAll:()=>[root],createElement:el,querySelector:()=>({content:'test'})},
 window:{setTimeout(fn,ms){timeouts.set(++next,{fn,ms});return next;},clearTimeout(id){timeouts.delete(id);}},
 AbortController,URL,Date,
 fetch:(_url,options)=>new Promise((_resolve,reject)=>options.signal.addEventListener('abort',()=>reject(Object.assign(new Error('aborted'),{name:'AbortError'}))))
 });
 const pending=nodes['[data-chat-form]'].events.submit({preventDefault(){}});
 assert.equal(nodes['[data-chat-send]'].disabled,true);
 [...timeouts.values()].find(x=>x.ms===35000).fn();await pending;
 assert.equal(nodes['[data-chat-send]'].disabled,false);assert.equal(nodes['[data-chat-input]'].disabled,false);
 assert.equal(nodes['[data-chat-typing]'].hidden,true);
 assert.match(bubbles.at(-1).children[0].textContent,/timed out/);
 assert.equal(timeouts.size,0);
});
