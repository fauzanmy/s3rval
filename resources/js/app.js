// Loaded with defer, so the DOM is ready when this module runs.
import './features/theme-toggles.js';
import './features/sidebar-toggle.js';
import './components/toggle.js';
import './components/alert-dismiss.js';
import './components/password-toggle.js';
import './components/dropzone.js';
import './components/modal-fill.js';
import './components/copy-url.js';
import './components/auto-submit.js';
import './components/image-preview.js';
import './components/upload.js';
import './components/delete-folder.js';
// Last, after the components that call preventDefault on submit
import './components/submit-once.js';
