import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';

const vuePath = fileURLToPath(new URL('./MePractice.vue', import.meta.url));
const source = readFileSync(vuePath, 'utf8');
const { descriptor, errors: parseErrors } = parse(source, { filename: 'MePractice.vue' });

test('MePractice.vue parses and compiles cleanly with @vue/compiler-sfc', () => {
    assert.equal(parseErrors.length, 0);
    assert.ok(descriptor.scriptSetup, 'script setup block must exist');
    assert.ok(descriptor.template, 'template block must exist');

    const compiledScript = compileScript(descriptor, { id: 'me-practice-test' });
    assert.ok(compiledScript.content.length > 0);

    const compiledTemplate = compileTemplate({
        source: descriptor.template.content,
        filename: 'MePractice.vue',
        id: 'me-practice-test',
        compilerOptions: {
            bindingMetadata: compiledScript.bindings,
        },
    });
    assert.equal(compiledTemplate.errors.length, 0);
});

test('MePractice.vue renders accessible native audio without autoplay and with preload=none', () => {
    const template = descriptor.template.content;
    assert.match(template, /<audio\b/);
    assert.match(template, /\bcontrols\b/);
    assert.match(template, /preload="none"/);
    assert.doesNotMatch(template, /\bautoplay\b/i);
    assert.match(template, /:aria-label="[^"]*exam_number[^"]*"/);
    assert.match(template, /w-full min-w-0/);
    assert.match(template, /@error="markAudioError\(resource\.id\)"/);
    assert.match(template, /retryAudio\(resource\.id\)/);
});

test('MePractice.vue uses native links for PDF view and download', () => {
    const template = descriptor.template.content;
    assert.match(template, /<UiButton[^>]*\bnative\b[^>]*:href="resource\.pdf_url"[^>]*target="_blank"/s);
    assert.match(template, /<UiButton[^>]*\bnative\b[^>]*:href="buildDownloadUrl\(resource\.pdf_url\)"/s);
    assert.match(source, /\?download=1/);
});

test('MePractice.vue provides all five grade selection options via Inertia Link', () => {
    assert.match(source, /const grades = \[1, 2, 3, 4, 5\]/);
    const template = descriptor.template.content;
    assert.match(template, /<Link[^>]*v-for="g in grades"[^>]*preserve-scroll/s);
    assert.match(template, /route\('portal\.student\.me-practice',\s*\{\s*grade:\s*g\s*\}\)/);
});

test('MePractice.vue shows honest empty state, dynamic resource count, and self-practice notice', () => {
    const template = descriptor.template.content;
    assert.match(template, /<UiEmptyState[^>]*v-if="resourceCount === 0"/s);
    assert.match(source, /const resourceCount = computed\(\(\) => props\.resources\.length\)/);
    assert.match(template, /\{\{\s*resourceCount\s*\}\}\s*đề hiện có/);
    assert.doesNotMatch(template, /15 đề/);
    assert.match(template, /<UiAlert[^>]*type="info"/);
    assert.match(template, /không chấm điểm trực tuyến/i);
    assert.match(template, /không kèm đáp án/i);
});
