// Livewire injects its own runtime (and Alpine) on pages that use components.
// Application-wide scripts go here.
import './form-errors';
import './form-focus';
import { handleExpiredPages } from './session-expired';

handleExpiredPages();
