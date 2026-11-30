import './bootstrap/alpine';
import './bootstrap/http';
import './components';

// Every module's guardian and student portal components
import.meta.glob('../../modules/*/resources/js/portal/**/*.js', { eager: true });
