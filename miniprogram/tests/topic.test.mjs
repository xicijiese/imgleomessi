import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function setup() {
    let page; const pending = [], navigation = [];
    class RequestError extends Error { constructor(code, message) { super(message); this.code = code; } }
    const request = { RequestError, getJson(path, params) {
        let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
        const entry = { path, params, resolve, reject, aborted: false }; pending.push(entry);
        return { promise, abort() { entry.aborted = true; } };
    } };
    const module = { exports: {} };
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/topic/index.ts', import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText, { Error, module, exports: module.exports, Page(options) { page = options; },
        getCurrentPages: () => [{ route: 'pages/topics/index' }, page],
        wx: { navigateTo: value => navigation.push(value), navigateBack: () => navigation.push('back') },
        require: path => path.endsWith('/local-preview-image') ? { localPreviewImage: async () => null } : request });
    page.setData = values => Object.assign(page.data, values); page._slug = 'champion';
    return { page, pending, navigation, RequestError };
}
const payload = (ids, number = 1, more = true) => ({ schema_version: 1, topic: { slug: 'champion', title: '冠军相册', count: 23 },
    albums: { data: ids.map(slug => ({ slug, title: slug, image_url: null })), page: number, has_more: more, next_page: more ? number + 1 : null } });

test('专题关联相册分页失败保留缩略图，重试相同页并去重', async () => {
    const { page, pending } = setup(); let load = page.load(); assert.equal(pending[0].path, '/api/mini/v1/topics/champion');
    pending[0].resolve(payload(['a'])); await load;
    load = page.load(true); pending[1].reject(new Error('断网')); await load;
    assert.equal(page.data.items[0].slug, 'a'); assert.ok(page.data.moreError);
    load = page.load(true); assert.equal(pending[2].params.page, 2); pending[2].resolve(payload(['a', 'b'], 2, false)); await load;
    assert.deepEqual(Array.from(page.data.items, item => item.slug), ['a', 'b']);
});
test('点击关联相册进入对应详情，返回后不重新加载专题', async () => {
    const { page, pending, navigation } = setup(); const load = page.load(); pending[0].resolve(payload(['a'])); await load;
    page.openAlbum({ currentTarget: { dataset: { slug: 'a' } } });
    assert.equal(navigation[0].url, '/pages/album/index?slug=a');
    page.onHide(); page.onShow(); assert.equal(pending.length, 1); assert.equal(page.data.items.length, 1);
    page.back(); assert.equal(navigation[1], 'back');
});
test('专题下架后清除旧相册，非法路径不请求，离页丢弃迟到响应', async () => {
    const { page, pending, RequestError } = setup(); let load = page.load(); pending[0].resolve(payload(['a'])); await load;
    load = page.load(true); pending[1].reject(new RequestError('404', '下架')); await load;
    assert.equal(page.data.items.length, 0); assert.equal(page.data.unavailable, true);
    load = page.load(); page.onHide(); pending[2].resolve(payload(['late'])); await load;
    assert.equal(page.data.response, null); assert.equal(pending[2].aborted, true);
    page._slug = '../private'; await page.load(); assert.equal(pending.length, 3);
});
test('版本或专题标识错误不显示错相册，重试可恢复', async () => {
    const { page, pending } = setup(); let load = page.load(); pending[0].resolve({ ...payload(['a']), schema_version: 99 }); await load;
    assert.equal(page.data.response, null); assert.ok(page.data.error);
    load = page.load(); const wrong = payload(['a']); wrong.topic.slug = 'wrong'; pending[1].resolve(wrong); await load; assert.equal(page.data.items.length, 0);
    load = page.load(); pending[2].resolve(payload(['a'])); await load; assert.equal(page.data.error, ''); assert.equal(page.data.items[0].slug, 'a');
});

test('无关联相册保留专题导读，可展开收起且不出现图片区域', async () => {
    const { page, pending } = setup(); const load = page.load(); pending[0].resolve(payload([], 1, false)); await load;
    assert.ok(page.data.response.topic); assert.equal(page.data.items.length, 0);
    page.toggleDescription(); assert.equal(page.data.descriptionOpen, true);
    page.toggleDescription(); assert.equal(page.data.descriptionOpen, false);
    const template = readFileSync(new URL('../pages/topic/index.wxml', import.meta.url), 'utf8');
    assert.ok(template.includes('暂无关联相册')); assert.ok(!template.includes('openPhoto'));
});

test('发布配置变化时保留旧内容，重新加载从第一页使用新版本', async () => {
    const { page, pending, RequestError } = setup();
    let load = page.load(); const initial = { ...payload(['a']), config_version: 2 }; pending[0].resolve(initial); await load;
    load = page.load(true); assert.equal(pending[1].params.config_version, 2);
    pending[1].reject(new RequestError('409', '配置已更新')); await load;
    assert.equal(page.data.items.length, 1); assert.equal(page.data.reloadRequired, true);
    page.retryMore(); assert.equal(pending[2].params.page, 1); assert.equal(pending[2].params.config_version, undefined);
    pending[2].resolve({ ...payload(['b'], 1, false), config_version: 3 }); await new Promise(resolve => setTimeout(resolve, 0));
    assert.equal(page.data.response.config_version, 3); assert.equal(page.data.items.length, 1); assert.equal(page.data.reloadRequired, false);
});
