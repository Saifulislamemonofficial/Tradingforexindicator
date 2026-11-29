import './bootstrap';

// Livewire 3 ships Alpine.js. Import the ESM build so Alpine stores and
// components can be registered before Livewire boots. The layout uses
// @livewireScriptConfig instead of @livewireScripts for this reason.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';

import registerThemeStore from './tradepilot/theme';
import registerCharts from './tradepilot/charts';

registerThemeStore(Alpine);
registerCharts(Alpine);

Livewire.start();
