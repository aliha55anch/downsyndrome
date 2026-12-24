// Runs inside assets/pptx-frame.html, never on a site page: slides are absolutely
// positioned HTML, so any site-wide rule (img, svg, p, table, line-height...) that
// reaches them moves or resizes elements. The page controls live in pptx-player.js.
import { createPptxViewer } from 'pptx-vanilla-viewer';
import 'pptx-vanilla-viewer/styles.css';

window.createPptxFrame = (callbacks) => {
  const viewer = createPptxViewer(document.getElementById('viewer'), {
    editable: false,
    showToolbar: false,
    showThumbnails: false,
    showCompatibilityToasts: false,
    autosave: false,
    locale: 'en',
    // The slide runs edge to edge and grows to whatever size the frame is.
    fitPadding: 0,
    maxFitScale: null,
    // The site has never allowed requests to Google from this viewer.
    googleFonts: false,
    onLoad: ({ slideCount }) => {
      callbacks.onLoad(slideCount);
      watchSize();
    },
    onSlideChange: (index) => callbacks.onSlideChange(index),
    onError: (message) => callbacks.onError(message),
  });

  // Tells the page how tall the frame must be: the slide's shape, plus whatever
  // the viewer shows around it (the speaker notes bar).
  const report = () => {
    const viewport = document.querySelector('.pptxv-viewport');
    const stage = document.querySelector('.pptxv-stage');
    if (!viewport || !stage || !stage.offsetWidth || !viewport.clientHeight) return;
    callbacks.onSize(stage.offsetHeight / stage.offsetWidth, window.innerHeight - viewport.clientHeight);
  };

  let observer;
  const watchSize = () => {
    observer?.disconnect();
    observer = new ResizeObserver(report);
    const viewport = document.querySelector('.pptxv-viewport');
    if (viewport) observer.observe(viewport);
    report();
  };

  window.addEventListener('keydown', () => callbacks.onKeydown());

  return {
    // The source comes from the parent window, so `instanceof File` would be
    // false here and the file's bytes have to be copied into this window.
    load: async (source) => {
      if (typeof source === 'string') return viewer.loadUrl(source);
      const foreign = new Uint8Array(await source.arrayBuffer());
      const bytes = new Uint8Array(foreign.length);
      bytes.set(foreign);
      return viewer.loadFile(bytes);
    },
    next: () => viewer.next(),
    prev: () => viewer.prev(),
    getCurrentSlide: () => viewer.getCurrentSlide?.() ?? 0,
    getSlideCount: () => viewer.getSlideCount?.() ?? 0,
  };
};
