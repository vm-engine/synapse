<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs synapseAdvSelect from the JS stub in Node against a fake $wire, so the empty-value
 * handling and the server-follow watcher are exercised, not just present.
 * `server(value)` stands in for a Livewire response changing the model.
 */
it('reads an empty model as no selection and follows server-side model changes', function () {
    $node = (new ExecutableFinder)->find('node');
    if ($node === null) {
        $this->markTestSkipped('node is not installed');
    }

    $js = (string) file_get_contents(__DIR__.'/../../../stubs/synapps/resources/js/synapse-components.js');
    expect(preg_match('#// adv-select:start(.*)// adv-select:end#s', $js, $match))->toBe(1);

    $script = <<<'JS'
        const registry = {};
        const Alpine = { data: (name, factory) => { registry[name] = factory; } };
        const Livewire = { interceptMessage() {} };
        const window = { addEventListener() {}, removeEventListener() {} };
        const document = { activeElement: null };
        JS.$match[1].<<<'JS'

        const tick = () => new Promise(resolve => setTimeout(resolve, 0));

        function mount(model, { options = [], multiple = false, loadMethod = null, loaded = null, searchMethod = null, emptyValue } = {}) {
            const store = { field: model };
            const watchers = [];
            const sets = [];
            const calls = [];
            const wire = {
                get: (path) => store[path],
                set(path, value) {
                    sets.push(value);
                    store[path] = value;
                    queueMicrotask(() => watchers.forEach(callback => callback(value)));
                },
                call: async (method, arg) => { calls.push([method, arg]); return loaded; },
                $watch: (path, callback) => { watchers.push(callback); },
            };
            // emptyValue left out = a 13-argument x-data (e.g. an older host view override).
            const select = registry.synapseAdvSelect([], multiple, searchMethod, loadMethod, 'field', 'label', 'value',
                options, 2, false, false, true, false, ...(emptyValue === undefined ? [] : [emptyValue]));
            Object.assign(select, { $wire: wire, $el: { closest: () => null }, $refs: {}, $nextTick: fn => fn() });
            const server = (value) => { store.field = value; watchers.forEach(callback => callback(value)); };

            return { select, sets, calls, server };
        }

        const failures = [];
        const check = (name, got, want) => {
            if (JSON.stringify(got) !== JSON.stringify(want)) {
                failures.push(`${name}: got ${JSON.stringify(got)}, want ${JSON.stringify(want)}`);
            }
        };
        const A = { value: 'a', label: 'Alpha' };
        const B = { value: 'b', label: 'Beta' };
        const ALL = { value: '', label: 'All' };
        const ZERO = { value: 0, label: 'None' };
        const REMOTE = { value: 'r', label: 'Remote' };

        (async () => {
            let m = mount('', { options: [A, B] });
            await m.select.init();
            check("'' selects nothing", m.select.selected, []);
            check("'' syncs nothing back", m.sets, []);

            m = mount('', { options: [ZERO, A] });
            await m.select.init();
            check("'' does not loosely match a 0 option", m.select.selected, []);

            m = mount('', { options: [ALL, A] });
            await m.select.init();
            check("an explicit '' option (\"All\") is still selected", m.select.selected, [ALL]);

            m = mount('a', { options: [A, B] });
            await m.select.init();
            await tick();
            m.sets.length = 0;
            m.server('');
            await tick();
            check('a server reset clears the box', m.select.selected, []);
            check('a server reset is not echoed back', m.sets, []);
            m.server('b');
            await tick();
            check('a server change is followed', m.select.selected, [B]);

            m = mount(null, { options: [A], loadMethod: 'loadIt', loaded: [{ value: 9, label: 'Nine' }] });
            await m.select.init();
            m.server(9);
            await tick();
            check('a server value outside the options is loaded', m.select.selected, [{ value: 9, label: 'Nine' }]);
            check('through loadMethod', m.calls, [['loadIt', 9]]);

            m = mount(null, { options: [A, B], loadMethod: 'loadIt' });
            await m.select.init();
            m.select.select(B);
            await tick();
            check('an own selection is kept', m.select.selected, [B]);
            check('an own selection is not reloaded', m.calls, []);
            check('an own selection is synced once', m.sets, ['b']);

            m = mount(null, { options: [A] });
            await m.select.init();
            m.server('a');
            await tick();
            m.select.clearSelection();
            check('clearing a server-set value reaches the server', m.sets, [null]);

            m = mount(null, { options: [A] });
            await m.select.init();
            m.server('');
            await tick();
            m.select.clearSelection();
            check('following an empty value does not arm a clear', m.sets, []);

            m = mount('a', { options: [A], emptyValue: '' });
            await m.select.init();
            await tick();
            m.sets.length = 0;
            m.select.clearSelection();
            check('clearing sends empty-value for a string property', m.sets, ['']);

            m = mount(null, { searchMethod: 'searchIt' });
            m.select.search = 'a';
            await m.select.fetch();
            check('remote search waits for min-search-length characters', m.calls, []);
            m.select.search = 'ab';
            await m.select.fetch();
            check('remote search runs at exactly min-search-length characters', m.calls, [['searchIt', 'ab']]);

            m = mount(['a', 'r'], { multiple: true, options: [A], loadMethod: 'loadIt', loaded: [A, REMOTE] });
            await m.select.init();
            await tick();
            m.calls.length = 0;
            m.server(['r']);
            await tick();
            check('multiple: a server-side removal is followed', m.select.selected, [REMOTE]);
            check('multiple: known labels are reused, not reloaded', m.calls, []);

            console.log(failures.join('\n'));
        })().catch(error => console.log(String(error.stack)));
        JS;

    // Through stdin: Windows can't take a script this long as an argument.
    $process = new Process([$node]);
    $process->setInput($script);
    $process->run();

    expect($process->getErrorOutput())->toBe('')->and(trim($process->getOutput()))->toBe('');
});
