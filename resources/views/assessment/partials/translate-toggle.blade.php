{{--
    Translate button for COBIT English text (activity descriptions, practice names).
    Mark plain-text elements with the data-translate attribute. Uses the browser's on-device
    Translator API (Chrome 138+): no external service, no API key. Unsupported browsers get a hint.
--}}
<button type="button" class="{{ $buttonClass ?? 'btn btn-outline-secondary btn-sm' }} js-translate-toggle"
        title="Terjemahkan teks activity COBIT ke Bahasa Indonesia">
    <i class="fas fa-language me-1"></i><span class="js-translate-label">Terjemahkan (ID)</span>
</button>

@once
    @push('scripts')
        <script>
        (() => {
            const LABEL_TRANSLATE = 'Terjemahkan (ID)';
            const LABEL_ORIGINAL = 'Teks Asli (EN)';
            const cache = new Map();
            let translatorPromise = null;
            let translated = false;
            let busy = false;

            const setButtons = (label, disabled) => {
                document.querySelectorAll('.js-translate-toggle').forEach((button) => {
                    button.disabled = disabled;
                    const labelEl = button.querySelector('.js-translate-label');
                    if (labelEl) labelEl.textContent = label;
                });
            };

            const getTranslator = async () => {
                if (!('Translator' in self)) return null;
                const options = { sourceLanguage: 'en', targetLanguage: 'id' };
                if (await Translator.availability(options) === 'unavailable') return null;
                translatorPromise ??= Translator.create({
                    ...options,
                    monitor(monitor) {
                        monitor.addEventListener('downloadprogress', (event) => {
                            setButtons(`Mengunduh bahasa ${Math.round(event.loaded * 100)}%`, true);
                        });
                    },
                });
                return translatorPromise;
            };

            const toggle = async () => {
                if (busy) return;
                const nodes = Array.from(document.querySelectorAll('[data-translate]'));

                if (translated) {
                    nodes.forEach((node) => {
                        if (node.dataset.originalText !== undefined) node.textContent = node.dataset.originalText;
                    });
                    translated = false;
                    setButtons(LABEL_TRANSLATE, false);
                    return;
                }

                busy = true;
                setButtons('Menerjemahkan...', true);
                try {
                    const translator = await getTranslator();
                    if (!translator) {
                        alert('Browser ini belum mendukung terjemahan bawaan.\nGunakan Google Chrome versi terbaru, atau klik kanan halaman lalu pilih "Terjemahkan ke Bahasa Indonesia".');
                        setButtons(LABEL_TRANSLATE, false);
                        return;
                    }

                    for (const [index, node] of nodes.entries()) {
                        const original = node.dataset.originalText ?? node.textContent.trim();
                        node.dataset.originalText = original;
                        if (!original) continue;
                        if (!cache.has(original)) cache.set(original, await translator.translate(original));
                        node.textContent = cache.get(original);
                        setButtons(`Menerjemahkan ${index + 1}/${nodes.length}`, true);
                    }

                    translated = true;
                    setButtons(LABEL_ORIGINAL, false);
                } catch (error) {
                    console.error(error);
                    translatorPromise = null;
                    nodes.forEach((node) => {
                        if (node.dataset.originalText !== undefined) node.textContent = node.dataset.originalText;
                    });
                    alert('Terjemahan gagal. Silakan coba lagi.');
                    setButtons(LABEL_TRANSLATE, false);
                } finally {
                    busy = false;
                }
            };

            document.addEventListener('click', (event) => {
                if (event.target.closest('.js-translate-toggle')) toggle();
            });
        })();
        </script>
    @endpush
@endonce
