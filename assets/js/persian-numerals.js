/* Persian numerals in visible text and placeholders. Never rewrite IDs, form values, URLs or secrets. */
(function(){'use strict';const fa='۰۱۲۳۴۵۶۷۸۹';let busy=false;
function localize(root){
 const target=root instanceof Element?root:document.body;if(!target)return;
 const walker=document.createTreeWalker(target,NodeFilter.SHOW_TEXT,{acceptNode(n){return /[0-9]/.test(n.nodeValue||'') && n.parentElement && !n.parentElement.closest('script,style,code,pre,textarea,[data-ascii-digits]')?NodeFilter.FILTER_ACCEPT:NodeFilter.FILTER_REJECT;}});
 const todo=[];let n;while(n=walker.nextNode())todo.push(n);
 for(const text of todo)text.nodeValue=text.nodeValue.replace(/[0-9]/g,d=>fa[Number(d)]);
 for(const input of target.querySelectorAll('input[placeholder],textarea[placeholder]'))input.placeholder=input.placeholder.replace(/[0-9]/g,d=>fa[Number(d)]);
}
function boot(){localize(document.body);const observer=new MutationObserver(records=>{if(busy)return;busy=true;try{for(const record of records){for(const node of record.addedNodes){if(node.nodeType===1)localize(node);else if(node.nodeType===3 && /[0-9]/.test(node.nodeValue||'') && node.parentElement && !node.parentElement.closest('script,style,code,pre,textarea,[data-ascii-digits]'))node.nodeValue=node.nodeValue.replace(/[0-9]/g,d=>fa[Number(d)]);}}}finally{busy=false;}});observer.observe(document.body,{childList:true,subtree:true});}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();})();
