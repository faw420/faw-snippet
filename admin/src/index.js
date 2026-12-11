import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';

import App from './app';

domReady(() => {
    const container = document.getElementById('faw-snippet-app');

    if (!container) return;

    const root = createRoot(container);

    root.render(<App />);
});