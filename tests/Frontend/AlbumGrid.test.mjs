import { compileScript, parse } from '@vue/compiler-sfc';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import ts from 'typescript';
import * as Vue from 'vue';
const require = createRequire(import.meta.url);
function load(name) {
 const filename=fileURLToPath(new URL('../../resources/js/components/'+name+'.vue',import.meta.url));
 const {descriptor}=parse(readFileSync(filename,'utf8'),{filename});
 const script=compileScript(descriptor,{id:name,inlineTemplate:true});
 const code=ts.transpileModule(script.content,{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022}}).outputText;
 const module={exports:{}};
 new Function('require','module','exports',code)(require,module,module.exports);
 return module.exports.default;
}
function node(tag, text = '') {
    return {
        tag,
        tagName: tag.toUpperCase(),
        text,
        props: {},
        children: [],
        parent: null,
        addEventListener() {},
        removeEventListener() {},
    };
}

function detach(child) {
    if (!child.parent) return;
    const siblings = child.parent.children;
    siblings.splice(siblings.indexOf(child), 1);
    child.parent = null;
}

const renderer = Vue.createRenderer({
    createElement: node,
    createText: (text) => node('#text', text),
    createComment: (text) => node('#comment', text),
    setText: (element, text) => {
        element.text = text;
    },
    setElementText: (element, text) => {
        element.text = text;
        element.children = [];
    },
    patchProp: (element, key, _, value) => {
        element.props[key] = value;
    },
    insert(child, parent, anchor) {
        detach(child);
        const position = anchor ? parent.children.indexOf(anchor) : -1;
        parent.children.splice(
            position < 0 ? parent.children.length : position,
            0,
            child,
        );
        child.parent = parent;
    },
    remove: detach,
    parentNode: (element) => element.parent,
    nextSibling: (element) =>
        element.parent?.children[
            element.parent.children.indexOf(element) + 1
        ] ?? null,
});

function all(root, predicate) {
    return [
        root,
        ...root.children.flatMap((child) => all(child, predicate)),
    ].filter(predicate);
}

test('缩略图分批显示，跨批次选图使用全相册序号并标记当前图片', async t => {
 const previous=global.window;global.window={};
 const root=node('root');const selected=[];
 const photos=Array.from({length:125},(_,i)=>({id:i+1,uuid:String(i+1),title:'图'+(i+1),image_url:'/thumb.jpg',alt:'图'}));
 const app=renderer.createApp(load('AlbumThumbnailGrid'),{photos,currentUuid:'125',pending:false,onSelect:n=>selected.push(n)});
 app.mount(root);t.after(()=>{app.unmount();global.window=previous;});
 const cards=()=>all(root,n=>n.tag==='button' && String(n.props['aria-label']||'').startsWith('查看第'));
 assert.equal(cards().length,60);
 const more=()=>all(root,n=>n.tag==='button' && !n.props['aria-label'])[0];
 more().props.onClick();await Vue.nextTick();assert.equal(cards().length,120);
 more().props.onClick();await Vue.nextTick();assert.equal(cards().length,125);
 cards()[124].props.onClick();assert.deepEqual(selected,[125]);
 assert.equal(cards()[124].props['aria-current'],'true');
 assert.equal(more(),undefined);
});
test('浏览模式按钮显示选中状态并发出切换事件',async t=>{
 const root=node('root');const changes=[];
 const app=renderer.createApp(load('AlbumViewMode'),{mode:'slideshow',onChange:m=>changes.push(m)});app.mount(root);t.after(()=>app.unmount());
 const buttons=all(root,n=>n.tag==='button');
 assert.equal(buttons[0].props['aria-pressed'],true);
 buttons[1].props.onClick();assert.deepEqual(changes,['grid']);
});
