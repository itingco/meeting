(() => {
    const form = document.getElementById('phone-upload');
    const recorder = document.getElementById('recorder-root');
    const formats = JSON.parse(form.dataset.formats);
    const aliases = {'3ga':'3gp', '3gpp':'3gp', mp4:'m4a', oga:'ogg', opus:'ogg'};
    const picker = form.querySelector('#phone-file');
    const title = form.querySelector('#phone-title');
    const button = form.querySelector('button');
    const progress = form.querySelector('progress');
    const status = form.querySelector('[role=status]');
    const chunkSize = 1024 * 1024;
    const order = form.querySelector('#phone-order');
    const collator = new Intl.Collator('id', {numeric: true, sensitivity: 'base'});
    function selectedFiles() {
        return Array.from(picker.files).sort((a, b) => collator.compare(a.name, b.name))
            .map(file => {
                const ext = file.name.split('.').pop().toLowerCase();
                const format = Object.hasOwn(aliases, ext) ? aliases[ext] : ext;
                return {file, format, parts: Math.ceil(file.size / chunkSize)};
            });
    }
    let busy = false;
    let upload = null;

    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin', body,
            headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}
        });
        const data = await response.json().catch(() => null);
        if (response.status === 419 || response.status === 401 || response.redirected)
            throw new Error('Sesi berakhir. Masuk kembali untuk mengunggah.');
        if (response.status === 413) throw new Error('Batas unggah server terlalu kecil. Izinkan minimal 2 MB per permintaan.');
        if (!response.ok || !data) throw new Error(data?.error || data?.message || 'Server tidak dapat menerima rekaman.');
        return data;
    }

    picker.addEventListener('change', () => {
        upload = null;
        const files = selectedFiles();
        order.hidden = files.length < 2;
        order.querySelector('ol').replaceChildren(...files.map(({file}) => {
            const li = document.createElement('li');
            li.textContent = file.name;
            return li;
        }));
        progress.hidden = true;
        status.textContent = '';
        title.disabled = false;
        button.textContent = 'Unggah & buat notulen';
    });

    window.addEventListener('beforeunload', event => {
        if (!busy) return;
        event.preventDefault();
        event.returnValue = '';
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const files = selectedFiles();
        const count = files.reduce((sum, item) => sum + item.parts, 0);
        const invalid = files.find(item => !item.file.size || !Object.hasOwn(formats, item.format));
        if (invalid || !count || count > 1024) {
            status.textContent = invalid ? invalid.file.name + ' kosong atau formatnya tidak didukung.'
                : 'Pilih rekaman dengan total maksimal 1.024 bagian. Setiap file dibulatkan ke atas per 1 MB.';
            return;
        }
        const {file, format} = files[0];
        if (document.getElementById('record-badge').textContent.trim() !== 'Siap merekam' ||
            !document.getElementById('recovery-notice').classList.contains('hidden')) {
            status.textContent = 'Selesaikan rekaman mikrofon terlebih dahulu.';
            return;
        }

        busy = picker.disabled = title.disabled = button.disabled = recorder.inert = true;
        progress.hidden = false;
        progress.value = upload?.percent || 0;
        status.textContent = 'Menyiapkan unggahan…';
        try {
            if (!upload) {
                const body = new FormData();
                body.set('title', title.value.trim() || file.name.replace(/\.[^.]+$/, '').slice(0, 180));
                body.set('file_format', format);
                body.set('header', file.slice(0, 64), 'header.part');
                const meeting = await post(recorder.dataset.createUrl, body);
                upload = {url: recorder.dataset.urlBase + '/' + meeting.uuid, next: 0, percent: 0};
            }
            let start = 0;
            for (const [index, item] of files.entries()) {
                while (upload.next < start + item.parts) {
                    const part = upload.next - start;
                    status.textContent = 'File ' + (index + 1) + '/' + files.length + ' · ' + item.file.name
                        + ' · Bagian ' + (part + 1) + '/' + item.parts + '. Tetap buka halaman ini.';
                    const body = new FormData();
                    body.set('sequence', String(upload.next));
                    body.set('mime_type', formats[item.format]);
                    if (index > 0 && part === 0) body.set('file_start', '1');
                    body.set('audio', item.file.slice(part * chunkSize, (part + 1) * chunkSize), 'audio.part');
                    await post(upload.url + '/chunks', body);
                    upload.next++;
                    progress.value = upload.percent = Math.floor(upload.next * 100 / count);
                }
                start += item.parts;
            }
            status.textContent = 'Unggahan selesai. Menyiapkan notulen…';
            const finish = new FormData();
            finish.set('expected_chunks', String(count));
            await post(upload.url + '/finish', finish);
            busy = false;
            window.location.assign(upload.url);
        } catch (error) {
            busy = picker.disabled = button.disabled = recorder.inert = false;
            title.disabled = !!upload;
            status.textContent = navigator.onLine ? error.message : 'Koneksi terputus. Sambungkan kembali lalu lanjutkan unggahan.';
            button.textContent = upload ? 'Lanjutkan unggahan' : 'Coba lagi';
        }
    });
})();
