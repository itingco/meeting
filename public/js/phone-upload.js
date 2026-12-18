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
        const file = picker.files[0];
        const ext = file?.name.split('.').pop().toLowerCase();
        const format = Object.hasOwn(aliases, ext) ? aliases[ext] : ext;
        if (!file || !Object.hasOwn(formats, format) || !file.size || file.size > 1024 * chunkSize) {
            status.textContent = 'Pilih rekaman dengan format yang didukung, tidak kosong, dan maksimal 1 GB (1.024 MB).';
            return;
        }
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
            const count = Math.ceil(file.size / chunkSize);
            while (upload.next < count) {
                const i = upload.next;
                status.textContent = 'Mengunggah bagian ' + (i + 1) + ' dari ' + count + '. Tetap buka halaman ini.';
                const body = new FormData();
                body.set('sequence', String(i));
                body.set('mime_type', formats[format]);
                body.set('audio', file.slice(i * chunkSize, (i + 1) * chunkSize), 'audio.part');
                await post(upload.url + '/chunks', body);
                upload.next++;
                progress.value = upload.percent = Math.floor(upload.next * 100 / count);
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
