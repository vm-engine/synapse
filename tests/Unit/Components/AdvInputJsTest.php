<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Runs the adv-input helpers from the JS stub in Node so the filtering rules are checked, not just present. */
it('filters, transforms, limits and labels like the adv-input spec', function () {
    $node = (new ExecutableFinder)->find('node');
    if ($node === null) {
        $this->markTestSkipped('node is not installed');
    }

    $js = (string) file_get_contents(__DIR__.'/../../../stubs/synapps/resources/js/synapse-components.js');
    preg_match('#// adv-input-helpers:start(.*)// adv-input-helpers:end#s', $js, $match);

    $script = ($match[1] ?? '').<<<'JS'
        const base = { allow: null, pattern: null, case: null, max: null, exact: false, left: 'left' };
        const clean = [
            [{ allow: '[0-9]' }, '00a1-2 3', '001' + '23'],              // digits only, leading zeros kept
            [{ allow: '[0-9]' }, '１２3', '3'],                           // full-width digits are not 0-9
            [{ allow: '[0-9\\-/]' }, '12-34/56x', '12-34/56'],           // literal list
            [{ pattern: '[A-Z]' }, 'aB1C', 'BC'],                        // regex per character
            [{ allow: '[A-Z]', case: 'upper' }, 'abc1', 'ABC'],          // case first, then filter
            [{ case: 'lower' }, 'AbC', 'abc'],
            [{ allow: '[0-9]', max: 4 }, '12 3456789', '1234'],          // limit after filtering
            [{ allow: '[0-9]', pattern: '[1-5]' }, '1672435', '12435'],  // allow AND pattern
            [{}, 'anything goes ✓', 'anything goes ✓'],                  // nothing configured: untouched
        ];
        const failures = [];
        clean.forEach(([cfg, input, want]) => {
            const got = synapseAdvInputClean(input, { ...base, ...cfg });
            if (got !== want) failures.push(`clean(${input}) = ${got}, want ${want}`);
        });

        const state = [
            [{ max: null }, 5, 'ok'], [{ max: 10 }, 8, 'ok'], [{ max: 10 }, 9, 'warn'], [{ max: 10 }, 10, 'full'],
            [{ max: 16, exact: true }, 15, 'ok'], [{ max: 16, exact: true }, 16, 'done'],
        ];
        state.forEach(([cfg, count, want]) => {
            const got = synapseAdvInputState(count, { ...base, ...cfg });
            if (got !== want) failures.push(`state(${count}, ${JSON.stringify(cfg)}) = ${got}, want ${want}`);
        });

        const label = [
            [{}, 12, '12'], [{ max: 50 }, 12, '12/50'], [{ max: 16, exact: true }, 12, '12/16 · 4 left'], [{ max: 16, exact: true }, 16, '16/16 · 0 left'],
        ];
        label.forEach(([cfg, count, want]) => {
            const got = synapseAdvInputLabel(count, { ...base, ...cfg });
            if (got !== want) failures.push(`label(${count}) = ${got}, want ${want}`);
        });
        console.log(failures.join('\n'));
        JS;

    $process = new Process([$node, '-e', $script]);
    $process->run();

    expect($process->getErrorOutput())->toBe('')->and(trim($process->getOutput()))->toBe('');
});
