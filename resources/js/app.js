import Alpine from 'alpinejs';
import modal from './lib/modal.js';

window.Alpine = Alpine;

Alpine.data('modal', modal);

Alpine.start();
