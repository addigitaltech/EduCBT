import '@fontsource-variable/inter';
import Alpine from 'alpinejs';
import { createIcons, icons } from 'lucide';
import 'katex/dist/katex.min.css';
import renderMathInElement from 'katex/contrib/auto-render';
import './exam.js';

window.Alpine = Alpine;
Alpine.start();

// One icon library (Lucide). Every icon in the interface sits next to a visible
// text label, so a missing icon never hides meaning.
// Phase 9 will trim this to only the icons in use to reduce the download size.
createIcons({ icons });

// Formulas (Phase 3). Question text is plain text; anything between $ ... $ (inline) or
// $$ ... $$ (display) is drawn by KaTeX, which is bundled with the application so it works
// with no internet connection. trust:false stops formulas from running links or HTML, and
// throwOnError:false shows a broken formula as plain text instead of breaking the page.
const MATH_OPTIONS = {
    delimiters: [
        { left: '$$', right: '$$', display: true },
        { left: '$', right: '$', display: false },
    ],
    throwOnError: false,
    trust: false,
    strict: 'ignore',
};

window.renderMath = (root) => {
    root.querySelectorAll('[data-math]').forEach((el) => {
        if (el.dataset.mathDone === 'yes') {
            return;
        }
        renderMathInElement(el, MATH_OPTIONS);
        el.dataset.mathDone = 'yes';
    });
};

// Live preview while writing a question: shows the text typed in the field named by
// data-preview-for, as plain text, with its formulas drawn.
const bindPreview = (target) => {
    const source = document.getElementById(target.dataset.previewFor);
    if (!source) {
        return;
    }

    let timer = null;
    const update = () => {
        target.textContent = source.value;
        renderMathInElement(target, MATH_OPTIONS);
    };

    source.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(update, 250);
    });
    update();
};

document.addEventListener('DOMContentLoaded', () => {
    window.renderMath(document);
    document.querySelectorAll('[data-preview-for]').forEach(bindPreview);
});
