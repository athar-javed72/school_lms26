import './bootstrap/alpine';
import './bootstrap/http';
import './components';

// Every module's staff components, e.g. modules/Attendance/resources/js/app/attendanceMarkingGrid.js
import.meta.glob('../../modules/*/resources/js/app/**/*.js', { eager: true });
