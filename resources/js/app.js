import { initChromeArcs } from './chrome-arcs';

document.querySelectorAll('[data-chrome-arcs]').forEach((root) => initChromeArcs(root));
