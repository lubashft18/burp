import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdtemp, mkdir, readFile, readdir, realpath, rm } from 'node:fs/promises';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';

const root = fileURLToPath(new URL('../', import.meta.url));
const scratch = await mkdtemp(path.join(os.tmpdir(), 'dropzone-test-'));
await mkdir(path.join(scratch, 'sessions'));
await mkdir(path.join(scratch, 'incoming'));
const listener = net.createServer();
listener.listen(0, '127.0.0.1');
await once(listener, 'listening');
const port = listener.address().port;
await new Promise(resolve => listener.close(resolve));
const base = `http://127.0.0.1:${port}`;
let server;
let logs = '';
let checks = 0;

function check(condition, description) {
    assert.ok(condition, description);
    checks++;
    console.log(`PASS: ${description}`);
}

async function start(state = path.join(scratch, 'private')) {
    const env = { ...process.env, DROPZONE_STATE_DIR: state };
    delete env.DROPZONE_FLAG;
    server = spawn(process.env.PHP_BINARY || 'php', [
        '-d', `session.save_path=${path.join(scratch, 'sessions')}`,
        '-d', `upload_tmp_dir=${path.join(scratch, 'incoming')}`,
        '-d', 'display_errors=0', '-d', 'display_startup_errors=0',
        '-d', 'upload_max_filesize=12M', '-d', 'post_max_size=14M',
        '-S', `127.0.0.1:${port}`, '-t', root,
    ], { cwd: root, env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] });
    let startupError;
    server.on('error', error => { startupError = error; });
    server.stdout.on('data', data => { logs += data; });
    server.stderr.on('data', data => { logs += data; });
    for (let attempt = 0; attempt < 50; attempt++) {
        if (startupError) throw startupError;
        try {
            const response = await fetch(base, { signal: AbortSignal.timeout(500) });
            await response.text();
            return;
        } catch { await delay(100); }
    }
    throw new Error('PHP server did not become ready.');
}

async function stop() {
    if (server && server.exitCode === null) {
        const exited = once(server, 'exit');
        server.kill();
        await exited;
    }
    server = undefined;
}

async function session() {
    const response = await fetch(base);
    const html = await response.text();
    const csrf = html.match(/name="csrf" value="([a-f0-9]+)"/)?.[1];
    assert.equal(response.status, 200);
    assert.ok(csrf, 'CSRF field present');
    return { csrf, cookie: response.headers.get('set-cookie').split(';')[0], html };
}

async function upload(client, name, content = 'test upload') {
    const body = new FormData();
    body.set('csrf', client.csrf);
    if (name !== null) body.set('file', new Blob([content]), name);
    const response = await fetch(base, { method: 'POST', headers: { Cookie: client.cookie }, body });
    return { code: response.status, data: await response.json() };
}

try {
    await start();
    const client = await session();
    check(!client.html.includes('FLAG{'), 'No flag in initial HTML');
    let response = await upload(client, 'example.php');
    check(response.code === 422 && response.data.status === 'blocked' && !response.data.flag, 'Lowercase .php blocked without flag');
    for (const name of ['notes.txt', 'picture.png', 'archive.zip', 'program.exe', 'shell.php.txt', 'no-extension', '.htaccess', 'another.phtml', '<script>.html']) {
        response = await upload(client, name);
        check(response.code === 200 && response.data.status === 'accepted' && !response.data.flag, `Accepts ${name} without flag`);
    }
    response = await upload(client, 'empty.bin', '');
    check(response.code === 200 && response.data.status === 'accepted', 'Empty file accepted');
    response = await upload(client, 'double.txt.php');
    check(response.code === 422 && !response.data.flag, 'Final lowercase PHP extension blocked');
    response = await upload({ ...client, csrf: 'invalid' }, 'example.PHP');
    check(response.code === 403 && !response.data.flag, 'Invalid CSRF cannot reveal flag');
    response = await upload(client, null);
    check(response.code === 400 && !response.data.flag, 'Missing upload handled');
    response = await upload(client, 'large.txt', 'x'.repeat(10 * 1024 * 1024 + 1));
    check(response.code === 413 && !response.data.flag, 'Application size limit enforced');
    check(!(await readdir(path.join(scratch, 'private'))).includes('flag.secret'), 'No flag created before a solve');

    const payload = '<?php echo "INERT_CONTENT"; ?>';
    response = await upload(client, 'example.pHp', payload);
    check(response.code === 200 && response.data.status === 'solved' && /^FLAG\{[a-f0-9]{40}\}$/.test(response.data.flag), 'Mixed-case PHP bypass reveals generated flag');
    const flag = response.data.flag;
    check(await readFile(path.join(scratch, 'private', 'flag.secret'), 'utf8') === flag, 'Flag persisted in private state');
    const saved = await readdir(path.join(scratch, 'private', 'uploads'));
    check(saved.every(name => /^[a-f0-9]{32}\.bin$/.test(name)), 'Uploads saved using random inert filenames');
    const contents = await Promise.all(saved.map(name => readFile(path.join(scratch, 'private', 'uploads', name), 'utf8')));
    check(contents.filter(value => value === payload).length === 1, 'PHP payload saved as unchanged bytes');
    const second = await session();
    response = await upload(second, 'example.PHP', payload);
    check(response.code === 200 && response.data.flag === flag, 'Flag stable across sessions');
    const page = await fetch(base, { headers: { Cookie: second.cookie } });
    check(!(await page.text()).includes(flag), 'Winner page source still has no flag');
    for (const route of ['/flag.secret', `/uploads/${saved[0]}`, '/internal/challenge.php']) {
        const res = await fetch(base + route);
        check([403, 404].includes(res.status) && !(await res.text()).includes(flag), `Private route unavailable: ${route}`);
    }
    for (const filename of ['index.php', 'internal/challenge.php', 'assets/app.js', 'assets/style.css', 'README.md', 'OPERATOR.md']) {
        check(!(await readFile(path.join(root, filename), 'utf8')).includes(flag), `Actual flag absent from ${filename}`);
    }
    await stop();
    await start();
    response = await upload(await session(), 'restart.PHP');
    check(response.code === 200 && response.data.flag === flag, 'Flag persists across server restart');
    await stop();
    await start(path.join(root, 'assets'));
    response = await upload(await session(), 'test.txt');
    check(response.code === 500 && !response.data.flag && !JSON.stringify(response.data).includes(root), 'Public state directory refused without path disclosure');
    console.log(`\n${checks} integration checks passed.`);
} catch (error) {
    console.error(error);
    console.error(logs);
    process.exitCode = 1;
} finally {
    await stop();
    const resolved = await realpath(scratch);
    const temp = await realpath(os.tmpdir());
    assert.equal(path.dirname(resolved), temp, 'Cleanup must stay within the OS temp directory');
    assert.ok(path.basename(resolved).startsWith('dropzone-test-'), 'Cleanup must target this test directory');
    await rm(resolved, { recursive: true, force: true });
}
