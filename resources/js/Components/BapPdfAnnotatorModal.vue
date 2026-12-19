<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import * as pdfjsLib from 'pdfjs-dist';
import PdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?worker';
import { PDFDocument, degrees } from 'pdf-lib';

const props = defineProps({
    show: { type: Boolean, default: false },
    record: { type: Object, default: null },
    signerName: { type: String, default: '' },
});

const emit = defineEmits(['close', 'saved']);

const PARAF_STORAGE_KEY = 'iams_bap_user_paraf_v1';

// PDF loading state
const loadingPdf = ref(false);
const loadError = ref('');
const saving = ref(false);
const saveError = ref('');
const pageCount = ref(0);
const currentPage = ref(1);
const zoomScale = ref(1.0);
const renderingPage = ref(false);

let originalPdfBytes = null;
let pdfJsDoc = null;
let activePdfWorker = null;
let currentRenderTask = null;
let loadSeq = 0;
let renderSeq = 0;

// Canvas refs
const pdfCanvasRef = ref(null);
const overlayCanvasRef = ref(null);
const pageViewportSize = ref({ width: 0, height: 0 });

// Annotation state: { [pageNumber]: Annotation[] }
const annotationsByPage = ref({});
const activeTool = ref('redact'); // 'redact' | 'strike' | 'pen' | 'text' | 'paraf'
const redactMode = ref('white'); // 'white' | 'blur'
const activeColor = ref('#111827'); // black, red, blue
const strokeSize = ref('md'); // 'sm' | 'md' | 'lg'
const textDraft = ref('');
const textSize = ref('md'); // 'sm' | 'md' | 'lg'
const textFontFamily = ref('serif'); // 'serif' | 'sans'
const textOpaqueBg = ref(true);
const parafSize = ref('md'); // 'sm' | 'md' | 'lg'
const parafIncludeCaption = ref(true);
const parafCaptionText = ref('');

// Paraf / TTD pad & upload
const savedParafDataUrl = ref('');
const showParafPad = ref(false);
const parafPadCanvasRef = ref(null);
const parafUploadInputRef = ref(null);
const removeWhiteBgOnUpload = ref(true);
let parafPadDrawing = false;
let parafPadHasStroke = false;
const parafImageCache = new Map();

// Drawing / dragging state on PDF overlay
let isPointerDown = false;
let activeDraftAnnotation = null;
let draggingAnnotationRef = null;
let dragOffset = { x: 0, y: 0 };

// Optional simultaneous BAP number update & note
const alsoUpdateNumber = ref(false);
const editSeqNumber = ref('');
const editFormattedNumber = ref('');
const correctionNote = ref('');

const colorChoices = [
    { value: '#111827', label: 'Hitam' },
    { value: '#dc2626', label: 'Merah' },
    { value: '#1d4ed8', label: 'Biru' },
];

const totalAnnotationCount = computed(() => {
    return Object.values(annotationsByPage.value).reduce((sum, list) => sum + (Array.isArray(list) ? list.length : 0), 0);
});

const currentPageAnnotations = computed(() => annotationsByPage.value[currentPage.value] || []);

const todayShortLabel = computed(() => {
    const d = new Date();
    const dd = String(d.getDate()).padStart(2, '0');
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const yyyy = d.getFullYear();
    return `${dd}/${mm}/${yyyy}`;
});

const loadSavedParaf = () => {
    try {
        const stored = localStorage.getItem(PARAF_STORAGE_KEY);
        if (stored && stored.startsWith('data:image/png;base64,')) {
            savedParafDataUrl.value = stored;
        }
    } catch {
        // ignore storage restrictions
    }
};

const loadImageElement = (dataUrl) => {
    if (parafImageCache.has(dataUrl)) {
        return Promise.resolve(parafImageCache.get(dataUrl));
    }
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => {
            parafImageCache.set(dataUrl, img);
            resolve(img);
        };
        img.onerror = reject;
        img.src = dataUrl;
    });
};

const getStrokeWidthRatio = (size) => {
    if (size === 'sm') return 0.0022;
    if (size === 'lg') return 0.0055;
    return 0.0036;
};

const getFontSizeRatio = (size) => {
    if (size === 'sm') return 0.014;
    if (size === 'lg') return 0.024;
    return 0.0185;
};

const getParafWidthRatio = (size) => {
    if (size === 'sm') return 0.11;
    if (size === 'lg') return 0.21;
    return 0.155;
};

const cancelActiveRender = async () => {
    if (!currentRenderTask) return;
    const task = currentRenderTask;
    currentRenderTask = null;
    try {
        task.cancel();
        await task.promise;
    } catch {
        // ignore RenderingCancelledException
    }
};

const destroyPdfSession = async () => {
    await cancelActiveRender();
    if (pdfJsDoc) {
        try {
            await pdfJsDoc.destroy();
        } catch {
            // ignore
        }
        pdfJsDoc = null;
    }
    if (activePdfWorker) {
        try {
            activePdfWorker.terminate();
        } catch {
            // ignore
        }
        activePdfWorker = null;
    }
    pdfjsLib.GlobalWorkerOptions.workerPort = null;
};

const loadPdfDocument = async () => {
    if (!props.record) return;
    const sourceUrl = props.record.preview_stream_url || props.record.preview_url;
    if (!sourceUrl) {
        loadError.value = 'File PDF BAP tidak tersedia untuk dicoret.';
        return;
    }

    const myLoadSeq = ++loadSeq;
    loadingPdf.value = true;
    loadError.value = '';
    saveError.value = '';
    annotationsByPage.value = {};
    pageCount.value = 0;
    currentPage.value = 1;
    pageViewportSize.value = { width: 0, height: 0 };
    originalPdfBytes = null;

    await destroyPdfSession();

    try {
        const response = await fetch(sourceUrl, {
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!response.ok) {
            throw new Error(`Gagal memuat PDF (HTTP ${response.status}).`);
        }
        const buffer = await response.arrayBuffer();
        if (myLoadSeq !== loadSeq) return;

        originalPdfBytes = new Uint8Array(buffer);

        const workerInstance = new PdfWorker();
        activePdfWorker = workerInstance;
        pdfjsLib.GlobalWorkerOptions.workerPort = workerInstance;

        const loadingTask = pdfjsLib.getDocument({
            data: originalPdfBytes.slice(),
            disableWorkerRendering: true,
        });
        pdfjsLib.GlobalWorkerOptions.workerPort = null;

        const loadedDoc = await loadingTask.promise;
        if (myLoadSeq !== loadSeq) {
            loadedDoc.destroy().catch(() => {});
            try {
                workerInstance.terminate();
            } catch {
                // ignore
            }
            return;
        }

        pdfJsDoc = loadedDoc;
        pageCount.value = pdfJsDoc.numPages || 1;
        currentPage.value = 1;
        loadingPdf.value = false;

        await nextTick();
        await renderCurrentPage();
    } catch (err) {
        if (myLoadSeq !== loadSeq) return;
        loadError.value = err?.message || 'Gagal membuka file PDF BAP.';
        loadingPdf.value = false;
    }
};

const renderCurrentPage = async () => {
    if (!pdfJsDoc) return;
    const myRenderSeq = ++renderSeq;
    renderingPage.value = true;

    await cancelActiveRender();
    if (myRenderSeq !== renderSeq || !pdfJsDoc) return;

    try {
        const page = await pdfJsDoc.getPage(currentPage.value);
        if (myRenderSeq !== renderSeq) return;

        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const displayViewport = page.getViewport({ scale: zoomScale.value });
        const renderViewport = page.getViewport({ scale: zoomScale.value * dpr });

        const targetW = Math.max(1, Math.floor(renderViewport.width));
        const targetH = Math.max(1, Math.floor(renderViewport.height));
        const cssW = Math.max(1, Math.floor(displayViewport.width));
        const cssH = Math.max(1, Math.floor(displayViewport.height));

        // Render to an offscreen canvas first so rapid zoom/page clicks never leave a blank canvas
        const tempCanvas = document.createElement('canvas');
        tempCanvas.width = targetW;
        tempCanvas.height = targetH;

        const task = page.render({
            canvas: tempCanvas,
            viewport: renderViewport,
        });
        currentRenderTask = task;

        try {
            await task.promise;
        } catch (err) {
            if (err?.name === 'RenderingCancelledException' || myRenderSeq !== renderSeq) {
                return;
            }
            throw err;
        } finally {
            if (currentRenderTask === task) {
                currentRenderTask = null;
            }
        }

        if (myRenderSeq !== renderSeq) return;

        await nextTick();
        const pdfCanvas = pdfCanvasRef.value;
        const overlayCanvas = overlayCanvasRef.value;
        if (!pdfCanvas || !overlayCanvas) return;

        pdfCanvas.width = targetW;
        pdfCanvas.height = targetH;
        pdfCanvas.style.width = `${cssW}px`;
        pdfCanvas.style.height = `${cssH}px`;
        const pdfCtx = pdfCanvas.getContext('2d');
        pdfCtx.clearRect(0, 0, targetW, targetH);
        pdfCtx.drawImage(tempCanvas, 0, 0);

        overlayCanvas.width = targetW;
        overlayCanvas.height = targetH;
        overlayCanvas.style.width = `${cssW}px`;
        overlayCanvas.style.height = `${cssH}px`;

        pageViewportSize.value = { width: cssW, height: cssH };

        await redrawOverlayCanvas();
    } catch (err) {
        if (myRenderSeq === renderSeq && err?.name !== 'RenderingCancelledException') {
            loadError.value = err?.message || 'Gagal merender halaman PDF.';
        }
    } finally {
        if (myRenderSeq === renderSeq) {
            renderingPage.value = false;
        }
    }
};

const drawAnnotationListOnContext = async (ctx, width, height, annotations, sourcePdfCanvas = null) => {
    ctx.clearRect(0, 0, width, height);
    if (!Array.isArray(annotations) || !annotations.length) return;

    for (const item of annotations) {
        ctx.save();
        if (item.type === 'redact') {
            const rx = Math.round(Math.min(item.x, item.x + item.w) * width);
            const ry = Math.round(Math.min(item.y, item.y + item.h) * height);
            const rw = Math.max(1, Math.round(Math.abs(item.w) * width));
            const rh = Math.max(1, Math.round(Math.abs(item.h) * height));

            if (item.mode === 'blur' && sourcePdfCanvas && sourcePdfCanvas.width > 0 && sourcePdfCanvas.height > 0) {
                const sx = Math.max(0, Math.round((rx / width) * sourcePdfCanvas.width));
                const sy = Math.max(0, Math.round((ry / height) * sourcePdfCanvas.height));
                const sw = Math.max(1, Math.min(sourcePdfCanvas.width - sx, Math.round((rw / width) * sourcePdfCanvas.width)));
                const sh = Math.max(1, Math.min(sourcePdfCanvas.height - sy, Math.round((rh / height) * sourcePdfCanvas.height)));

                // Solid white backing so original crisp text never bleeds through
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(rx, ry, rw, rh);

                // Downscale + blur resample for strong, browser-consistent redaction blur
                const tinyW = Math.max(4, Math.round(rw / 14));
                const tinyH = Math.max(3, Math.round(rh / 14));
                const tiny = document.createElement('canvas');
                tiny.width = tinyW;
                tiny.height = tinyH;
                const tinyCtx = tiny.getContext('2d');
                tinyCtx.imageSmoothingEnabled = true;
                tinyCtx.drawImage(sourcePdfCanvas, sx, sy, sw, sh, 0, 0, tinyW, tinyH);

                ctx.beginPath();
                ctx.rect(rx, ry, rw, rh);
                ctx.clip();
                try {
                    ctx.filter = `blur(${Math.max(3, Math.round(width * 0.004))}px)`;
                } catch {
                    // fallback still uses downscaled pixel blur
                }
                ctx.imageSmoothingEnabled = true;
                ctx.drawImage(tiny, 0, 0, tinyW, tinyH, rx - 4, ry - 4, rw + 8, rh + 8);
                ctx.filter = 'none';
            } else {
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(rx, ry, rw, rh);
            }

            if (item._draft) {
                ctx.strokeStyle = '#2563eb';
                ctx.lineWidth = Math.max(1.5, width * 0.002);
                ctx.setLineDash([6, 4]);
                ctx.strokeRect(rx, ry, rw, rh);
                ctx.setLineDash([]);
            }
        } else if (item.type === 'strike') {
            ctx.strokeStyle = item.color || '#dc2626';
            ctx.lineWidth = Math.max(1.5, width * (item.lineWidthRatio || 0.0036));
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.moveTo(item.x1 * width, item.y1 * height);
            ctx.lineTo(item.x2 * width, item.y2 * height);
            ctx.stroke();

            // Double parallel audit strikethrough line when enabled
            if (item.doubleLine) {
                const offset = Math.max(2.5, ctx.lineWidth * 1.65);
                ctx.beginPath();
                ctx.moveTo(item.x1 * width, item.y1 * height + offset);
                ctx.lineTo(item.x2 * width, item.y2 * height + offset);
                ctx.stroke();
            }
        } else if (item.type === 'pen' && Array.isArray(item.points) && item.points.length > 1) {
            ctx.strokeStyle = item.color || '#dc2626';
            ctx.lineWidth = Math.max(1.5, width * (item.lineWidthRatio || 0.0036));
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.beginPath();
            ctx.moveTo(item.points[0].x * width, item.points[0].y * height);
            for (let i = 1; i < item.points.length; i++) {
                ctx.lineTo(item.points[i].x * width, item.points[i].y * height);
            }
            ctx.stroke();
        } else if (item.type === 'text' && item.text) {
            const fontPx = Math.max(10, Math.round(width * (item.fontSizeRatio || 0.0185)));
            const fontStack = item.fontFamily === 'serif'
                ? `"Times New Roman", Georgia, serif`
                : `"Figtree", "Segoe UI", Arial, sans-serif`;
            const weight = item.fontFamily === 'serif' ? '600' : '700';
            ctx.font = `${weight} ${fontPx}px ${fontStack}`;
            ctx.textBaseline = 'middle';
            const px = item.x * width;
            const py = item.y * height;

            const metrics = ctx.measureText(item.text);
            if (item.opaqueBg !== false) {
                const padX = fontPx * 0.25;
                const padY = fontPx * 0.22;
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(px - padX, py - fontPx * 0.55 - padY, metrics.width + padX * 2, fontPx * 1.15 + padY * 2);
            }

            ctx.fillStyle = item.color || '#111827';
            ctx.fillText(item.text, px, py);
        } else if (item.type === 'paraf' && item.dataUrl) {
            try {
                const img = await loadImageElement(item.dataUrl);
                const drawW = width * (item.widthRatio || 0.155);
                const aspect = img.naturalHeight && img.naturalWidth ? img.naturalHeight / img.naturalWidth : 0.45;
                const drawH = drawW * aspect;
                const x0 = item.x * width - drawW / 2;
                const y0 = item.y * height - drawH / 2;

                ctx.drawImage(img, x0, y0, drawW, drawH);

                if (item.caption) {
                    const capFontPx = Math.max(8, Math.round(width * 0.0115));
                    ctx.font = `600 ${capFontPx}px "Figtree", "Segoe UI", Arial, sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'top';
                    const capMetrics = ctx.measureText(item.caption);
                    const cx = item.x * width;
                    const cy = y0 + drawH + capFontPx * 0.15;
                    ctx.fillStyle = 'rgba(255, 255, 255, 0.9)';
                    ctx.fillRect(cx - capMetrics.width / 2 - 3, cy - 1, capMetrics.width + 6, capFontPx + 3);
                    ctx.fillStyle = item.color || '#111827';
                    ctx.fillText(item.caption, cx, cy);
                }
            } catch {
                // ignore broken image
            }
        }
        ctx.restore();
    }
};

const redrawOverlayCanvas = async () => {
    const canvas = overlayCanvasRef.value;
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const list = [...(annotationsByPage.value[currentPage.value] || [])];
    if (activeDraftAnnotation) {
        list.push(activeDraftAnnotation);
    }
    await drawAnnotationListOnContext(ctx, canvas.width, canvas.height, list, pdfCanvasRef.value);
};

const pushAnnotation = (annotation) => {
    const pageNum = currentPage.value;
    const existing = annotationsByPage.value[pageNum] ? [...annotationsByPage.value[pageNum]] : [];
    existing.push(annotation);
    annotationsByPage.value = {
        ...annotationsByPage.value,
        [pageNum]: existing,
    };
};

const getNormalizedPoint = (event) => {
    const canvas = overlayCanvasRef.value;
    if (!canvas) return { x: 0, y: 0 };
    const rect = canvas.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    const y = Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
    return { x, y };
};

const findExistingDraggableItem = (pt, targetType) => {
    const list = annotationsByPage.value[currentPage.value] || [];
    for (let i = list.length - 1; i >= 0; i--) {
        const item = list[i];
        if (item.type !== targetType) continue;
        if (targetType === 'text') {
            const estW = Math.max(0.12, Math.min(0.65, (item.text?.length || 6) * (item.fontSizeRatio || 0.0185) * 0.55));
            const estH = (item.fontSizeRatio || 0.0185) * 1.6;
            if (pt.x >= item.x - 0.01 && pt.x <= item.x + estW && Math.abs(pt.y - item.y) <= estH) {
                return item;
            }
        } else if (targetType === 'paraf') {
            const halfW = (item.widthRatio || 0.155) * 0.55;
            const halfH = halfW * 0.85;
            if (Math.abs(pt.x - item.x) <= halfW && Math.abs(pt.y - item.y) <= halfH) {
                return item;
            }
        }
    }
    return null;
};

const onOverlayPointerDown = async (event) => {
    if (loadingPdf.value || saving.value) return;
    event.preventDefault();
    const pt = getNormalizedPoint(event);

    if (overlayCanvasRef.value?.setPointerCapture) {
        try {
            overlayCanvasRef.value.setPointerCapture(event.pointerId);
        } catch {
            // ignore
        }
    }

    if (activeTool.value === 'text') {
        const existing = findExistingDraggableItem(pt, 'text');
        if (existing) {
            isPointerDown = true;
            draggingAnnotationRef = existing;
            dragOffset = { x: pt.x - existing.x, y: pt.y - existing.y };
            return;
        }
        const cleanText = String(textDraft.value || '').trim();
        if (!cleanText) {
            saveError.value = 'Ketik nomor BAP atau teks koreksi dulu di panel kanan, lalu klik pada PDF.';
            return;
        }
        saveError.value = '';
        const newItem = {
            type: 'text',
            x: pt.x,
            y: pt.y,
            text: cleanText,
            color: activeColor.value,
            fontSizeRatio: getFontSizeRatio(textSize.value),
            fontFamily: textFontFamily.value,
            opaqueBg: textOpaqueBg.value,
        };
        pushAnnotation(newItem);
        isPointerDown = true;
        draggingAnnotationRef = newItem;
        dragOffset = { x: 0, y: 0 };
        await redrawOverlayCanvas();
        return;
    }

    if (activeTool.value === 'paraf') {
        const existing = findExistingDraggableItem(pt, 'paraf');
        if (existing) {
            isPointerDown = true;
            draggingAnnotationRef = existing;
            dragOffset = { x: pt.x - existing.x, y: pt.y - existing.y };
            return;
        }
        if (!savedParafDataUrl.value) {
            showParafPad.value = true;
            await nextTick();
            initParafPadCanvas();
            return;
        }
        saveError.value = '';
        const captionText = parafIncludeCaption.value
            ? String(parafCaptionText.value || '').trim()
            : '';
        const newItem = {
            type: 'paraf',
            x: pt.x,
            y: pt.y,
            dataUrl: savedParafDataUrl.value,
            widthRatio: getParafWidthRatio(parafSize.value),
            color: activeColor.value,
            caption: captionText,
        };
        pushAnnotation(newItem);
        isPointerDown = true;
        draggingAnnotationRef = newItem;
        dragOffset = { x: 0, y: 0 };
        await redrawOverlayCanvas();
        return;
    }

    isPointerDown = true;
    draggingAnnotationRef = null;
    saveError.value = '';

    if (activeTool.value === 'redact') {
        activeDraftAnnotation = {
            type: 'redact',
            mode: redactMode.value,
            x: pt.x,
            y: pt.y,
            w: 0,
            h: 0,
            _draft: true,
        };
    } else if (activeTool.value === 'strike') {
        activeDraftAnnotation = {
            type: 'strike',
            x1: pt.x,
            y1: pt.y,
            x2: pt.x,
            y2: pt.y,
            color: activeColor.value,
            lineWidthRatio: getStrokeWidthRatio(strokeSize.value),
            doubleLine: true,
        };
    } else if (activeTool.value === 'pen') {
        activeDraftAnnotation = {
            type: 'pen',
            points: [pt],
            color: activeColor.value,
            lineWidthRatio: getStrokeWidthRatio(strokeSize.value),
        };
    }
    await redrawOverlayCanvas();
};

const onOverlayPointerMove = async (event) => {
    if (!isPointerDown) return;
    event.preventDefault();
    const pt = getNormalizedPoint(event);

    if (draggingAnnotationRef) {
        draggingAnnotationRef.x = Math.max(0, Math.min(1, pt.x - dragOffset.x));
        draggingAnnotationRef.y = Math.max(0, Math.min(1, pt.y - dragOffset.y));
        await redrawOverlayCanvas();
        return;
    }

    if (!activeDraftAnnotation) return;

    if (activeDraftAnnotation.type === 'redact') {
        activeDraftAnnotation.w = pt.x - activeDraftAnnotation.x;
        activeDraftAnnotation.h = pt.y - activeDraftAnnotation.y;
    } else if (activeDraftAnnotation.type === 'strike') {
        activeDraftAnnotation.x2 = pt.x;
        // Snap gently to horizontal unless dragged steeply vertically
        if (Math.abs(pt.y - activeDraftAnnotation.y1) < 0.025) {
            activeDraftAnnotation.y2 = activeDraftAnnotation.y1;
        } else {
            activeDraftAnnotation.y2 = pt.y;
        }
    } else if (activeDraftAnnotation.type === 'pen') {
        const pts = activeDraftAnnotation.points;
        const last = pts[pts.length - 1];
        const dx = pt.x - last.x;
        const dy = pt.y - last.y;
        if (dx * dx + dy * dy > 0.000004) {
            pts.push(pt);
        }
    }
    await redrawOverlayCanvas();
};

const onOverlayPointerUp = async () => {
    if (!isPointerDown) return;
    isPointerDown = false;

    if (draggingAnnotationRef) {
        draggingAnnotationRef = null;
        await redrawOverlayCanvas();
        return;
    }

    if (!activeDraftAnnotation) return;

    const finished = activeDraftAnnotation;
    activeDraftAnnotation = null;

    if (finished.type === 'redact') {
        const normX = Math.min(finished.x, finished.x + finished.w);
        const normY = Math.min(finished.y, finished.y + finished.h);
        const normW = Math.abs(finished.w);
        const normH = Math.abs(finished.h);
        if (normW >= 0.008 && normH >= 0.006) {
            pushAnnotation({
                type: 'redact',
                mode: finished.mode,
                x: normX,
                y: normY,
                w: normW,
                h: normH,
            });
        }
    } else if (finished.type === 'strike') {
        const dist = Math.hypot(finished.x2 - finished.x1, finished.y2 - finished.y1);
        if (dist >= 0.01) {
            pushAnnotation(finished);
        }
    } else if (finished.type === 'pen' && finished.points.length > 1) {
        pushAnnotation(finished);
    }
    await redrawOverlayCanvas();
};

const undoLastAnnotation = async () => {
    const pageNum = currentPage.value;
    const list = annotationsByPage.value[pageNum];
    if (!list || !list.length) return;
    annotationsByPage.value = {
        ...annotationsByPage.value,
        [pageNum]: list.slice(0, -1),
    };
    await redrawOverlayCanvas();
};

const clearCurrentPageAnnotations = async () => {
    const pageNum = currentPage.value;
    annotationsByPage.value = {
        ...annotationsByPage.value,
        [pageNum]: [],
    };
    await redrawOverlayCanvas();
};

const goToPage = async (target) => {
    if (!pdfJsDoc) return;
    const clamped = Math.max(1, Math.min(pageCount.value, target));
    if (clamped === currentPage.value) return;
    currentPage.value = clamped;
    await renderCurrentPage();
};

const adjustZoom = async (delta) => {
    const next = Math.max(0.6, Math.min(2.2, Number((zoomScale.value + delta).toFixed(2))));
    if (next === zoomScale.value) return;
    zoomScale.value = next;
    await renderCurrentPage();
};

const selectTool = async (tool) => {
    activeTool.value = tool;
    saveError.value = '';
    if (tool === 'paraf' && !savedParafDataUrl.value) {
        showParafPad.value = true;
        await nextTick();
        initParafPadCanvas();
    }
};

// --- Paraf Pad Canvas ---
const initParafPadCanvas = () => {
    const canvas = parafPadCanvasRef.value;
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    parafPadHasStroke = false;
};

const getParafPadPoint = (event) => {
    const canvas = parafPadCanvasRef.value;
    const rect = canvas.getBoundingClientRect();
    return {
        x: ((event.clientX - rect.left) / rect.width) * canvas.width,
        y: ((event.clientY - rect.top) / rect.height) * canvas.height,
    };
};

const onParafPadDown = (event) => {
    const canvas = parafPadCanvasRef.value;
    if (!canvas) return;
    event.preventDefault();
    if (canvas.setPointerCapture) {
        try {
            canvas.setPointerCapture(event.pointerId);
        } catch {
            // ignore
        }
    }
    const ctx = canvas.getContext('2d');
    const pt = getParafPadPoint(event);
    ctx.strokeStyle = activeColor.value === '#dc2626' ? '#111827' : activeColor.value;
    ctx.lineWidth = 4.2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.beginPath();
    ctx.moveTo(pt.x, pt.y);
    parafPadDrawing = true;
    parafPadHasStroke = true;
};

const onParafPadMove = (event) => {
    if (!parafPadDrawing) return;
    const canvas = parafPadCanvasRef.value;
    if (!canvas) return;
    event.preventDefault();
    const ctx = canvas.getContext('2d');
    const pt = getParafPadPoint(event);
    ctx.lineTo(pt.x, pt.y);
    ctx.stroke();
};

const onParafPadUp = () => {
    parafPadDrawing = false;
};

const saveParafFromPad = () => {
    const canvas = parafPadCanvasRef.value;
    if (!canvas || !parafPadHasStroke) return;

    // Trim transparent margins so the paraf stamps neatly
    const ctx = canvas.getContext('2d');
    const { width, height } = canvas;
    const imgData = ctx.getImageData(0, 0, width, height).data;
    let minX = width;
    let minY = height;
    let maxX = 0;
    let maxY = 0;

    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const alpha = imgData[(y * width + x) * 4 + 3];
            if (alpha > 10) {
                if (x < minX) minX = x;
                if (y < minY) minY = y;
                if (x > maxX) maxX = x;
                if (y > maxY) maxY = y;
            }
        }
    }

    if (maxX <= minX || maxY <= minY) return;

    const pad = 12;
    const sx = Math.max(0, minX - pad);
    const sy = Math.max(0, minY - pad);
    const sw = Math.min(width - sx, maxX - minX + pad * 2);
    const sh = Math.min(height - sy, maxY - minY + pad * 2);

    const trimmed = document.createElement('canvas');
    trimmed.width = sw;
    trimmed.height = sh;
    trimmed.getContext('2d').drawImage(canvas, sx, sy, sw, sh, 0, 0, sw, sh);

    const dataUrl = trimmed.toDataURL('image/png');
    savedParafDataUrl.value = dataUrl;
    parafImageCache.delete(dataUrl);
    try {
        localStorage.setItem(PARAF_STORAGE_KEY, dataUrl);
    } catch {
        // ignore
    }
    showParafPad.value = false;
};

const openParafPad = async () => {
    showParafPad.value = true;
    await nextTick();
    initParafPadCanvas();
};

const handleParafImageUpload = (event) => {
    const file = event.target?.files?.[0];
    if (!file) return;
    if (!String(file.type || '').startsWith('image/')) {
        saveError.value = 'File TTD harus berupa gambar (PNG, JPG, WEBP).';
        return;
    }

    const reader = new FileReader();
    reader.onload = () => {
        const img = new Image();
        img.onload = () => {
            const maxDim = 640;
            const scale = Math.min(1, maxDim / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
            const w = Math.max(1, Math.round(img.naturalWidth * scale));
            const h = Math.max(1, Math.round(img.naturalHeight * scale));

            const temp = document.createElement('canvas');
            temp.width = w;
            temp.height = h;
            const tCtx = temp.getContext('2d');
            tCtx.drawImage(img, 0, 0, w, h);

            const imageData = tCtx.getImageData(0, 0, w, h);
            const data = imageData.data;

            if (removeWhiteBgOnUpload.value) {
                for (let i = 0; i < data.length; i += 4) {
                    const r = data[i];
                    const g = data[i + 1];
                    const b = data[i + 2];
                    if (r > 225 && g > 225 && b > 225) {
                        data[i + 3] = 0;
                    } else if (r > 195 && g > 195 && b > 195) {
                        const brightness = (r + g + b) / 3;
                        const fade = Math.max(0, Math.min(255, Math.round(((225 - brightness) / 30) * data[i + 3])));
                        data[i + 3] = fade;
                    }
                }
                tCtx.putImageData(imageData, 0, 0);
            }

            // Auto-trim transparent edges
            let minX = w;
            let minY = h;
            let maxX = 0;
            let maxY = 0;
            for (let y = 0; y < h; y++) {
                for (let x = 0; x < w; x++) {
                    if (data[(y * w + x) * 4 + 3] > 12) {
                        if (x < minX) minX = x;
                        if (y < minY) minY = y;
                        if (x > maxX) maxX = x;
                        if (y > maxY) maxY = y;
                    }
                }
            }

            let outUrl = temp.toDataURL('image/png');
            if (maxX > minX && maxY > minY) {
                const pad = 8;
                const sx = Math.max(0, minX - pad);
                const sy = Math.max(0, minY - pad);
                const sw = Math.min(w - sx, maxX - minX + pad * 2);
                const sh = Math.min(h - sy, maxY - minY + pad * 2);
                const trimmed = document.createElement('canvas');
                trimmed.width = sw;
                trimmed.height = sh;
                trimmed.getContext('2d').drawImage(temp, sx, sy, sw, sh, 0, 0, sw, sh);
                outUrl = trimmed.toDataURL('image/png');
            }

            savedParafDataUrl.value = outUrl;
            parafImageCache.delete(outUrl);
            try {
                localStorage.setItem(PARAF_STORAGE_KEY, outUrl);
            } catch {
                // ignore quota errors
            }
            showParafPad.value = false;
            saveError.value = '';
        };
        img.src = String(reader.result || '');
    };
    reader.readAsDataURL(file);
    if (parafUploadInputRef.value) {
        parafUploadInputRef.value.value = '';
    }
};

const addNomorPrefixToDraft = () => {
    const val = String(textDraft.value || '').trim();
    if (!/^nomor\s*:/i.test(val)) {
        textDraft.value = `Nomor : ${val}`;
    }
};

// --- Export annotated PDF via pdf-lib & upload ---
const buildAnnotatedPdfFile = async () => {
    if (!originalPdfBytes || !pdfJsDoc) {
        throw new Error('Dokumen PDF belum siap.');
    }

    const pdfDoc = await PDFDocument.load(originalPdfBytes, { ignoreEncryption: true });
    const pdfPages = pdfDoc.getPages();

    for (const [pageKey, list] of Object.entries(annotationsByPage.value)) {
        if (!Array.isArray(list) || !list.length) continue;
        const pageIndex = Number(pageKey) - 1;
        const pdfPage = pdfPages[pageIndex];
        if (!pdfPage) continue;

        const jsPage = await pdfJsDoc.getPage(Number(pageKey));
        const baseViewport = jsPage.getViewport({ scale: 1 });
        const exportScale = 3;
        const offscreen = document.createElement('canvas');
        offscreen.width = Math.max(1, Math.round(baseViewport.width * exportScale));
        offscreen.height = Math.max(1, Math.round(baseViewport.height * exportScale));

        // If any redaction uses 'blur', render source page so blurred region matches the actual PDF pixels
        let sourcePageCanvas = null;
        if (list.some((item) => item.type === 'redact' && item.mode === 'blur')) {
            const blurViewport = jsPage.getViewport({ scale: 1.5 });
            sourcePageCanvas = document.createElement('canvas');
            sourcePageCanvas.width = Math.max(1, Math.round(blurViewport.width));
            sourcePageCanvas.height = Math.max(1, Math.round(blurViewport.height));
            await jsPage.render({
                canvas: sourcePageCanvas,
                viewport: blurViewport,
            }).promise;
        }

        const offCtx = offscreen.getContext('2d');
        await drawAnnotationListOnContext(offCtx, offscreen.width, offscreen.height, list, sourcePageCanvas);

        const pngDataUrl = offscreen.toDataURL('image/png');
        const pngBytes = await fetch(pngDataUrl).then((r) => r.arrayBuffer());
        const embeddedPng = await pdfDoc.embedPng(pngBytes);

        const { width, height } = pdfPage.getSize();
        const rot = ((pdfPage.getRotation().angle % 360) + 360) % 360;

        if (rot === 90) {
            pdfPage.drawImage(embeddedPng, {
                x: width,
                y: 0,
                width: height,
                height: width,
                rotate: degrees(90),
            });
        } else if (rot === 180) {
            pdfPage.drawImage(embeddedPng, {
                x: width,
                y: height,
                width,
                height,
                rotate: degrees(180),
            });
        } else if (rot === 270) {
            pdfPage.drawImage(embeddedPng, {
                x: 0,
                y: height,
                width: height,
                height: width,
                rotate: degrees(270),
            });
        } else {
            pdfPage.drawImage(embeddedPng, {
                x: 0,
                y: 0,
                width,
                height,
            });
        }
    }

    const outBytes = await pdfDoc.save();
    const safeName = String(props.record?.formatted_bap_number || `bap-${props.record?.id || 'doc'}`)
        .replace(/[\/\\:*?"<>|]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^-|-$/g, '');
    return new File([outBytes], `${safeName || 'bap'}_paraf.pdf`, { type: 'application/pdf' });
};

const saveAnnotatedPdf = async () => {
    if (!props.record || saving.value) return;
    if (totalAnnotationCount.value === 0) {
        saveError.value = 'Tambahkan minimal 1 coretan, teks koreksi, atau paraf pada PDF sebelum menyimpan.';
        return;
    }

    saving.value = true;
    saveError.value = '';

    try {
        const pdfFile = await buildAnnotatedPdfFile();
        const payload = new FormData();
        payload.append('annotated_pdf', pdfFile);
        if (correctionNote.value.trim() !== '') {
            payload.append('note', correctionNote.value.trim());
        }
        if (alsoUpdateNumber.value && editFormattedNumber.value.trim() !== '') {
            if (editSeqNumber.value !== '' && editSeqNumber.value !== null) {
                payload.append('bap_number', String(editSeqNumber.value));
            }
            payload.append('formatted_bap_number', editFormattedNumber.value.trim());
        }

        router.post(route('bap-numbers.annotated-pdf', props.record.id), payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                saving.value = false;
                emit('saved');
                emit('close');
            },
            onError: (errors) => {
                saving.value = false;
                const firstErr = Object.values(errors || {})[0];
                saveError.value = firstErr ? String(firstErr) : 'Gagal menyimpan PDF hasil coret & paraf.';
            },
            onFinish: () => {
                saving.value = false;
            },
        });
    } catch (err) {
        saving.value = false;
        saveError.value = err?.message || 'Gagal memproses file PDF.';
    }
};

const onKeyDown = (event) => {
    if (!props.show) return;
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') {
        if (['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName)) return;
        event.preventDefault();
        undoLastAnnotation();
    } else if (event.key === 'Escape' && !saving.value) {
        if (showParafPad.value) {
            showParafPad.value = false;
        } else {
            emit('close');
        }
    }
};

watch(
    () => [props.show, props.record?.id],
    async ([visible]) => {
        if (visible && props.record) {
            loadSavedParaf();
            activeTool.value = 'redact';
            redactMode.value = 'white';
            activeColor.value = '#111827';
            zoomScale.value = 1.0;
            textDraft.value = props.record?.formatted_bap_number || '';
            textFontFamily.value = 'serif';
            textOpaqueBg.value = true;
            const cleanSigner = String(props.signerName || '').trim();
            parafCaptionText.value = `Dikoreksi: ${cleanSigner || 'Pemeriksa'} · ${todayShortLabel.value}`;
            alsoUpdateNumber.value = false;
            editSeqNumber.value = props.record?.bap_number || '';
            editFormattedNumber.value = props.record?.formatted_bap_number || '';
            correctionNote.value = '';
            showParafPad.value = false;
            saveError.value = '';
            window.addEventListener('keydown', onKeyDown);
            await nextTick();
            await loadPdfDocument();
        } else {
            loadSeq++;
            renderSeq++;
            window.removeEventListener('keydown', onKeyDown);
            await destroyPdfSession();
            originalPdfBytes = null;
        }
    },
    { immediate: true }
);

onBeforeUnmount(() => {
    loadSeq++;
    renderSeq++;
    window.removeEventListener('keydown', onKeyDown);
    destroyPdfSession();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && record"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-black/60 p-2 sm:p-4"
        >
            <div class="bg-white rounded-xl border border-gray-200 shadow-2xl w-full max-w-[1320px] h-[94vh] flex flex-col overflow-hidden">
                <!-- Header -->
                <div class="px-4 sm:px-5 py-3 border-b border-gray-200 flex items-center justify-between gap-3 shrink-0 bg-white">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold text-gray-900 truncate">
                            Koreksi &amp; TTD PDF BAP - {{ record.formatted_bap_number }}
                        </h2>
                        <p class="text-[11px] text-gray-500 truncate">
                            Hapus/blur atau coret nomor yang salah, ganti teks nomor manual, lalu sisipkan TTD/paraf pengoreksi.
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="saving"
                        @click="$emit('close')"
                        class="text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100 cursor-pointer shrink-0"
                        title="Tutup"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Toolbar -->
                <div class="px-4 py-2 border-b border-gray-200 bg-gray-50/80 flex flex-wrap items-center justify-between gap-2 shrink-0 text-xs">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <div class="inline-flex items-center rounded-lg border border-gray-200 bg-white p-0.5">
                            <button
                                type="button"
                                @click="selectTool('redact')"
                                class="px-2.5 py-1 rounded-md font-medium transition-colors cursor-pointer"
                                :class="activeTool === 'redact' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100'"
                            >
                                Hapus / Blur
                            </button>
                            <button
                                type="button"
                                @click="selectTool('strike')"
                                class="px-2.5 py-1 rounded-md font-medium transition-colors cursor-pointer"
                                :class="activeTool === 'strike' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100'"
                            >
                                Coret
                            </button>
                            <button
                                type="button"
                                @click="selectTool('pen')"
                                class="px-2.5 py-1 rounded-md font-medium transition-colors cursor-pointer"
                                :class="activeTool === 'pen' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100'"
                            >
                                Pena
                            </button>
                            <button
                                type="button"
                                @click="selectTool('text')"
                                class="px-2.5 py-1 rounded-md font-medium transition-colors cursor-pointer"
                                :class="activeTool === 'text' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100'"
                            >
                                Ganti Teks
                            </button>
                            <button
                                type="button"
                                @click="selectTool('paraf')"
                                class="px-2.5 py-1 rounded-md font-medium transition-colors cursor-pointer"
                                :class="activeTool === 'paraf' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100'"
                            >
                                TTD / Paraf
                            </button>
                        </div>

                        <div class="h-5 w-px bg-gray-200 mx-1 hidden sm:block"></div>

                        <!-- Colors -->
                        <div class="inline-flex items-center gap-1.5 px-1">
                            <span class="text-[11px] text-gray-500">Warna:</span>
                            <button
                                v-for="c in colorChoices"
                                :key="c.value"
                                type="button"
                                @click="activeColor = c.value"
                                :title="c.label"
                                class="w-5 h-5 rounded-full border-2 transition-transform cursor-pointer"
                                :style="{ backgroundColor: c.value }"
                                :class="activeColor === c.value ? 'border-blue-500 scale-110 ring-2 ring-blue-200' : 'border-white shadow-xs'"
                            ></button>
                        </div>

                        <div class="h-5 w-px bg-gray-200 mx-1 hidden sm:block"></div>

                        <!-- Undo / Clear -->
                        <button
                            type="button"
                            :disabled="!currentPageAnnotations.length"
                            @click="undoLastAnnotation"
                            class="px-2.5 py-1 rounded-lg border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 disabled:opacity-40 cursor-pointer"
                            title="Batalkan langkah terakhir (Ctrl+Z)"
                        >
                            Undo
                        </button>
                        <button
                            type="button"
                            :disabled="!currentPageAnnotations.length"
                            @click="clearCurrentPageAnnotations"
                            class="px-2.5 py-1 rounded-lg border border-gray-200 bg-white text-red-600 hover:bg-red-50 disabled:opacity-40 cursor-pointer"
                        >
                            Hapus Halaman Ini
                        </button>
                    </div>

                    <!-- Page & Zoom controls -->
                    <div class="flex items-center gap-2">
                        <div v-if="pageCount > 1" class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-1.5 py-0.5">
                            <button
                                type="button"
                                :disabled="currentPage <= 1"
                                @click="goToPage(currentPage - 1)"
                                class="px-1.5 py-0.5 text-gray-600 hover:text-gray-900 disabled:opacity-40 cursor-pointer"
                            >
                                &lsaquo;
                            </button>
                            <span class="text-[11px] font-medium text-gray-700 tabular-nums px-1">
                                Hal {{ currentPage }} / {{ pageCount }}
                            </span>
                            <button
                                type="button"
                                :disabled="currentPage >= pageCount"
                                @click="goToPage(currentPage + 1)"
                                class="px-1.5 py-0.5 text-gray-600 hover:text-gray-900 disabled:opacity-40 cursor-pointer"
                            >
                                &rsaquo;
                            </button>
                        </div>

                        <div class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-1.5 py-0.5">
                            <button
                                type="button"
                                @click="adjustZoom(-0.2)"
                                class="px-1.5 py-0.5 text-gray-600 hover:text-gray-900 cursor-pointer"
                                title="Perkecil"
                            >
                                -
                            </button>
                            <span class="text-[11px] font-medium text-gray-700 tabular-nums w-10 text-center">
                                {{ Math.round(zoomScale * 100) }}%
                            </span>
                            <button
                                type="button"
                                @click="adjustZoom(0.2)"
                                class="px-1.5 py-0.5 text-gray-600 hover:text-gray-900 cursor-pointer"
                                title="Perbesar"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Main Workspace -->
                <div class="flex-1 min-h-0 flex flex-col lg:flex-row overflow-hidden">
                    <!-- Canvas Area -->
                    <div class="flex-1 min-w-0 min-h-0 overflow-auto bg-slate-100 p-4 flex justify-center items-start">
                        <div v-if="loadingPdf" class="py-20 text-center text-xs text-gray-500">
                            Memuat halaman PDF BAP...
                        </div>
                        <div v-else-if="loadError" class="py-16 max-w-md text-center space-y-2">
                            <div class="text-xs font-semibold text-red-600">{{ loadError }}</div>
                            <button
                                type="button"
                                @click="loadPdfDocument"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                Coba Muat Ulang
                            </button>
                        </div>
                        <div
                            v-show="!loadingPdf && !loadError"
                            class="relative inline-block bg-white shadow-md border border-gray-300 select-none"
                            :style="{
                                width: pageViewportSize.width ? `${pageViewportSize.width}px` : 'auto',
                                height: pageViewportSize.height ? `${pageViewportSize.height}px` : 'auto',
                            }"
                        >
                            <canvas ref="pdfCanvasRef" class="block"></canvas>
                            <canvas
                                ref="overlayCanvasRef"
                                class="absolute inset-0 touch-none"
                                :class="activeTool === 'text' ? 'cursor-text' : 'cursor-crosshair'"
                                @pointerdown="onOverlayPointerDown"
                                @pointermove="onOverlayPointerMove"
                                @pointerup="onOverlayPointerUp"
                                @pointercancel="onOverlayPointerUp"
                            ></canvas>
                        </div>
                    </div>

                    <!-- Right Options Sidebar -->
                    <div class="w-full lg:w-80 shrink-0 border-t lg:border-t-0 lg:border-l border-gray-200 bg-white flex flex-col min-h-0 overflow-y-auto p-4 space-y-4 text-xs">
                        <!-- Tool-specific controls -->
                        <div class="rounded-lg border border-gray-200 bg-gray-50/60 p-3 space-y-2.5">
                            <template v-if="activeTool === 'redact'">
                                <div class="font-semibold text-gray-800">Hapus / Blur Area PDF</div>
                                <p class="text-[11px] text-gray-500 leading-relaxed">
                                    Klik dan tarik kotak menutupi nomor BAP atau teks yang salah. Setelah ditutup, pilih <strong>Ganti Teks</strong> untuk menulis nomor baru di atasnya.
                                </p>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Mode Penutup</label>
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <button
                                            type="button"
                                            @click="redactMode = 'white'"
                                            class="py-1.5 px-2 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="redactMode === 'white'
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            Hapus (Putih)
                                        </button>
                                        <button
                                            type="button"
                                            @click="redactMode = 'blur'"
                                            class="py-1.5 px-2 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="redactMode === 'blur'
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            Blur Area
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <template v-else-if="activeTool === 'strike' || activeTool === 'pen'">
                                <div class="font-semibold text-gray-800">
                                    {{ activeTool === 'strike' ? 'Alat Coret Garis Ganda' : 'Alat Pena Bebas' }}
                                </div>
                                <p class="text-[11px] text-gray-500 leading-relaxed">
                                    {{ activeTool === 'strike'
                                        ? 'Klik dan tarik mendatar di atas nomor BAP yang salah untuk mencoretnya.'
                                        : 'Klik dan tarik bebas pada PDF untuk melingkari atau menandai bagian yang salah.' }}
                                </p>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Ketebalan Garis</label>
                                    <div class="grid grid-cols-3 gap-1">
                                        <button
                                            v-for="opt in [{ v: 'sm', l: 'Tipis' }, { v: 'md', l: 'Sedang' }, { v: 'lg', l: 'Tebal' }]"
                                            :key="opt.v"
                                            type="button"
                                            @click="strokeSize = opt.v"
                                            class="py-1 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="strokeSize === opt.v
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            {{ opt.l }}
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <template v-else-if="activeTool === 'text'">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-gray-800">Ganti Nomor / Teks Manual</span>
                                    <button
                                        type="button"
                                        @click="addNomorPrefixToDraft"
                                        class="text-[11px] font-medium text-blue-600 hover:underline cursor-pointer"
                                    >
                                        + &quot;Nomor : &quot;
                                    </button>
                                </div>
                                <p class="text-[11px] text-gray-500 leading-relaxed">
                                    Ketik nomor BAP pengganti, lalu klik pada PDF (tahan &amp; geser untuk meluruskan posisi).
                                </p>
                                <input
                                    v-model="textDraft"
                                    type="text"
                                    placeholder="Contoh: Nomor : 390/INTERNAL AUDIT/CS/XII/2026"
                                    class="w-full h-8 px-2.5 text-xs rounded-lg border-gray-300 bg-white text-gray-900 focus:border-blue-500 focus:ring-blue-500"
                                />
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Gaya Huruf</label>
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <button
                                            type="button"
                                            @click="textFontFamily = 'serif'"
                                            class="py-1 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="textFontFamily === 'serif'
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            Formal (Serif)
                                        </button>
                                        <button
                                            type="button"
                                            @click="textFontFamily = 'sans'"
                                            class="py-1 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="textFontFamily === 'sans'
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            Standar (Sans)
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Ukuran Teks</label>
                                    <div class="grid grid-cols-3 gap-1">
                                        <button
                                            v-for="opt in [{ v: 'sm', l: 'Kecil' }, { v: 'md', l: 'Sedang' }, { v: 'lg', l: 'Besar' }]"
                                            :key="opt.v"
                                            type="button"
                                            @click="textSize = opt.v"
                                            class="py-1 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="textSize === opt.v
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            {{ opt.l }}
                                        </button>
                                    </div>
                                </div>
                                <label class="inline-flex items-center gap-2 text-[11px] text-gray-700 cursor-pointer select-none">
                                    <input
                                        v-model="textOpaqueBg"
                                        type="checkbox"
                                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                    />
                                    <span>Tutup latar belakang teks dengan putih</span>
                                </label>
                            </template>

                            <template v-else-if="activeTool === 'paraf'">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-gray-800">TTD / Paraf Pengoreksi</span>
                                    <button
                                        type="button"
                                        @click="openParafPad"
                                        class="text-[11px] font-medium text-blue-600 hover:underline cursor-pointer"
                                    >
                                        {{ savedParafDataUrl ? 'Gambar Ulang' : 'Gambar TTD' }}
                                    </button>
                                </div>

                                <div v-if="savedParafDataUrl" class="rounded-lg border border-gray-200 bg-white p-2 flex flex-col items-center justify-center">
                                    <img :src="savedParafDataUrl" alt="TTD tersimpan" class="max-h-16 w-auto" />
                                    <span class="text-[10px] text-gray-400 mt-1">
                                        Klik pada PDF untuk menempel TTD (tahan &amp; geser untuk atur posisi)
                                    </span>
                                </div>
                                <button
                                    v-else
                                    type="button"
                                    @click="openParafPad"
                                    class="w-full py-2.5 rounded-lg border border-dashed border-gray-300 bg-white text-xs font-medium text-gray-600 hover:border-blue-400 hover:text-blue-600 cursor-pointer"
                                >
                                    Klik untuk menggambar TTD / Paraf
                                </button>

                                <!-- Upload TTD image option -->
                                <div class="space-y-1.5 pt-0.5">
                                    <input
                                        ref="parafUploadInputRef"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        class="hidden"
                                        @change="handleParafImageUpload"
                                    />
                                    <button
                                        type="button"
                                        @click="parafUploadInputRef?.click()"
                                        class="w-full py-1.5 px-2.5 rounded-lg border border-gray-300 bg-white text-[11px] font-medium text-gray-700 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Upload Gambar TTD (PNG / JPG)
                                    </button>
                                    <label class="inline-flex items-center gap-2 text-[11px] text-gray-600 cursor-pointer select-none">
                                        <input
                                            v-model="removeWhiteBgOnUpload"
                                            type="checkbox"
                                            class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                        />
                                        <span>Hapus latar putih otomatis saat upload TTD</span>
                                    </label>
                                </div>

                                <div class="space-y-1.5 pt-1 border-t border-gray-200/70">
                                    <label class="inline-flex items-center gap-2 text-[11px] text-gray-700 cursor-pointer select-none">
                                        <input
                                            v-model="parafIncludeCaption"
                                            type="checkbox"
                                            class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                        />
                                        <span>Sertakan keterangan pengoreksi di bawah TTD</span>
                                    </label>
                                    <input
                                        v-if="parafIncludeCaption"
                                        v-model="parafCaptionText"
                                        type="text"
                                        placeholder="Dikoreksi: Nama · 19/12/2026"
                                        class="w-full h-8 px-2.5 text-[11px] rounded-lg border-gray-300 bg-white text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Ukuran TTD / Paraf</label>
                                    <div class="grid grid-cols-3 gap-1">
                                        <button
                                            v-for="opt in [{ v: 'sm', l: 'Kecil' }, { v: 'md', l: 'Sedang' }, { v: 'lg', l: 'Besar' }]"
                                            :key="opt.v"
                                            type="button"
                                            @click="parafSize = opt.v"
                                            class="py-1 rounded border text-[11px] font-medium cursor-pointer"
                                            :class="parafSize === opt.v
                                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
                                        >
                                            {{ opt.l }}
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Optional simultaneous BAP number update -->
                        <div class="rounded-lg border border-gray-200 p-3 space-y-2.5">
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-gray-800 cursor-pointer select-none">
                                <input
                                    v-model="alsoUpdateNumber"
                                    type="checkbox"
                                    class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                />
                                <span>Sekalian ubah No. BAP di sistem</span>
                            </label>
                            <div v-if="alsoUpdateNumber" class="space-y-2 pt-1">
                                <div>
                                    <label class="block text-[11px] text-gray-600 mb-0.5">No. Urut</label>
                                    <input
                                        v-model="editSeqNumber"
                                        type="number"
                                        min="1"
                                        class="w-full h-8 px-2.5 text-xs rounded-lg border-gray-300 bg-white text-gray-900 focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[11px] text-gray-600 mb-0.5">Format Nomor BAP Baru</label>
                                    <input
                                        v-model="editFormattedNumber"
                                        type="text"
                                        class="w-full h-8 px-2.5 text-xs rounded-lg border-gray-300 bg-white text-gray-900 focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Optional note -->
                        <div>
                            <label class="block text-[11px] font-medium text-gray-700 mb-1">
                                Catatan Koreksi <span class="font-normal text-gray-400">(opsional)</span>
                            </label>
                            <textarea
                                v-model="correctionNote"
                                rows="2"
                                placeholder="Contoh: Koreksi nomor BAP 340 -> 390, sudah dicoret & diparaf."
                                class="w-full text-xs rounded-lg border-gray-300 bg-white text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                            ></textarea>
                        </div>

                        <div v-if="saveError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-[11px] text-red-700">
                            {{ saveError }}
                        </div>

                        <div class="pt-1 mt-auto space-y-2 border-t border-gray-100">
                            <div class="text-[11px] text-gray-500">
                                Total koreksi / TTD ditambahkan: <span class="font-semibold text-gray-900 tabular-nums">{{ totalAnnotationCount }}</span>
                            </div>
                            <button
                                type="button"
                                :disabled="saving || loadingPdf || totalAnnotationCount === 0"
                                @click="saveAnnotatedPdf"
                                class="w-full px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                            >
                                {{ saving ? 'Menyimpan PDF...' : 'Simpan PDF Hasil Koreksi' }}
                            </button>
                            <button
                                type="button"
                                :disabled="saving"
                                @click="$emit('close')"
                                class="w-full px-4 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                Batal
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mini Modal: Draw Paraf Pad -->
        <div
            v-if="show && showParafPad"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
        >
            <div class="bg-white rounded-xl border border-gray-200 shadow-2xl w-full max-w-md overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-900">Gambar TTD / Paraf Pengoreksi</h3>
                    <button
                        type="button"
                        @click="showParafPad = false"
                        class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="p-4 space-y-3">
                    <p class="text-xs text-gray-500">
                        Gambar tanda tangan atau paraf di kotak putih di bawah, atau upload gambar TTD dari file. Tersimpan otomatis di browser Anda.
                    </p>
                    <div class="rounded-lg border border-gray-300 bg-white overflow-hidden">
                        <canvas
                            ref="parafPadCanvasRef"
                            width="480"
                            height="200"
                            class="w-full h-40 touch-none cursor-crosshair block"
                            @pointerdown="onParafPadDown"
                            @pointermove="onParafPadMove"
                            @pointerup="onParafPadUp"
                            @pointercancel="onParafPadUp"
                        ></canvas>
                    </div>
                    <div class="flex items-center justify-between gap-2 pt-1">
                        <button
                            type="button"
                            @click="initParafPadCanvas"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Bersihkan
                        </button>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="showParafPad = false"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="saveParafFromPad"
                                class="px-4 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 cursor-pointer"
                            >
                                Pakai Paraf Ini
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
