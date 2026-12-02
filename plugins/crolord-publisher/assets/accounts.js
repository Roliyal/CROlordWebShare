(() => {
    'use strict';
    const root = document.querySelector('.cp-settings');
    const request = window.CrolordPublisher?.request;
    if (!root || !request) return;

    const queue = root.querySelector('.cp-environment-test');
    queue?.addEventListener('click', async () => {
        const output = root.querySelector('.cp-diagnostic-result');
        queue.disabled = true;
        output.textContent = '正在检查队列…';
        try {
            const result = await request({action: 'crolord_publisher_environment'});
            output.textContent = result.message;
        } catch (error) {
            output.textContent = error.message;
        } finally {
            queue.disabled = false;
        }
    });

    const buffer = root.querySelector('.cp-buffer');
    const load = buffer?.querySelector('.cp-buffer-load');
    load?.addEventListener('click', async () => {
        const output = buffer.querySelector('.cp-buffer-result');
        const select = buffer.querySelector('.cp-buffer-channel');
        const key = buffer.querySelector('.cp-buffer-key').value;
        load.disabled = true;
        output.textContent = '正在读取 Buffer 账号…';
        try {
            const result = await request({action: 'crolord_publisher_buffer_channels', key});
            const options = result.channels.map(channel => new Option(
                channel.name + ' · UID ' + channel.uid + (channel.unavailable ? ' · 连接需修复' : ''),
                channel.id
            ));
            select.replaceChildren(...(options.length ? options : [new Option('请先在 Buffer 连接 X', '')]));
            output.textContent = result.message;
        } catch (error) {
            output.textContent = error.message;
        } finally {
            load.disabled = false;
        }
    });
})();
