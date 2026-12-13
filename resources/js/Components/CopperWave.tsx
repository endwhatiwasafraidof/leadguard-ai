import { Pause, Play } from 'lucide-react';
import { memo, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';

type WaveProps = {
    mode: 'guest' | 'landing' | 'bot' | 'spam';
    phase?: number;
    running?: boolean;
};

const profiles = {
    guest: { spread: 1, strength: 0 },
    landing: { spread: 0.85, strength: 1 },
    bot: { spread: 0.68, strength: 0.58 },
    spam: { spread: 0.4, strength: 0.26 },
};

function waveTarget({ mode, phase = 0, running }: WaveProps) {
    const { spread, strength } = profiles[mode];
    const envelope = mode === 'spam' ? [1, 0.75, 0.3, 0, 0] : [0.65, 0.9, 1, 0.95, 0.55];
    return { spread, power: running ? strength * (envelope[phase] ?? 0) : 0 };
}

// Only the Bézier handles travel. Segment endpoints stay aligned with the facts.
function strand(guest: boolean, i: number, spread: number, angle: number, motion: number) {
    const t = i / (guest ? 24 : 29);
    const offset = angle - 2.4 * t;
    const bend = (x: number) => motion * Math.sin(offset - x / 62);
    const y = (x: number, height: number, weight = 1) =>
        ((guest ? 44 : 60) + height * spread + weight * bend(x)).toFixed(2);
    const shift = (x: number) => (x + 0.75 * bend(x + 95)).toFixed(2);

    if (guest) {
        return `M0 ${y(0, i - 13)} Q60 ${y(60, 26 - i * 2.2)} 120 44
            C${shift(190)} ${y(190, -89 + i * 5)} ${shift(278)} ${y(278, 91 - i * 6)} 360 44
            Q425 ${y(425, -32 + i * 3)} 480 ${y(480, 12 - i)}`;
    }

    // Both handles of the second arch bend in the same direction. Keep its peak inside the viewBox.
    return `M0 ${y(0, 14 - 34 * t)} Q60 ${y(60, 38 * t - 18)} 100 60
        C${shift(160)} ${y(160, 40 - 140 * t)} ${shift(185)} ${y(185, -72 + 195 * t)} 300 60
        C${shift(365)} ${y(365, 32 - 121 * t, 0.5)} ${shift(410)} ${y(410, 88 - 119 * t, 0.5)} 500 60
        Q555 ${y(555, 54 * t - 25)} 600 ${y(600, 6 - 20 * t)}`;
}

function useWave(guest: boolean, paused: boolean, target: ReturnType<typeof waveTarget>) {
    const paths = useRef<SVGGElement>(null);
    const goal = useRef(target);
    const state = useRef({ spread: target.spread, power: 0, angle: 0, elapsed: 0 });

    useLayoutEffect(() => { goal.current = target; }, [target]);

    useLayoutEffect(() => {
        const group = paths.current;
        const svg = group?.ownerSVGElement;
        if (!group || !svg || paused) return;

        const threads = Array.from(group.querySelectorAll('path'));
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const wave = state.current;
        let visible = false;
        let frame: number | null = null;
        let previous: number | null = null;

        function tick(now: number) {
            const dt = previous === null ? 0 : Math.min((now - previous) / 1000, 0.05);
            previous = now;
            wave.elapsed += dt;
            const ease = 1 - Math.exp(-dt / 0.19);
            wave.power += (goal.current.power - wave.power) * ease;
            wave.spread += (goal.current.spread - wave.spread) * ease;
            const intro = 1 - Math.exp(-wave.elapsed / 0.45);
            wave.angle += dt * (0.85 * intro + 5.2 * wave.power);
            const motion = 5 * intro + 20 * wave.power;
            const spread = wave.spread + 0.18 * wave.power;
            threads.forEach((path, i) => {
                path.setAttribute('d', strand(guest, i, spread, wave.angle, motion));
            });
            frame = requestAnimationFrame(tick);
        }

        function sync() {
            if (visible && !document.hidden && !reduced.matches) {
                if (frame === null) frame = requestAnimationFrame(tick);
            } else if (frame !== null) {
                cancelAnimationFrame(frame);
                frame = previous = null;
            }
        }

        const observer = new IntersectionObserver(entries => {
            if (paths.current !== group) return;
            visible = entries[entries.length - 1].intersectionRatio >= 0.001;
            sync();
        }, { threshold: 0.001 });
        observer.observe(svg);
        reduced.addEventListener('change', sync);
        document.addEventListener('visibilitychange', sync);
        return () => {
            observer.disconnect();
            observer.takeRecords();
            reduced.removeEventListener('change', sync);
            document.removeEventListener('visibilitychange', sync);
            visible = false;
            sync();
        };
    }, [guest, paused]);

    return paths;
}

export const CopperWave = memo(function CopperWave(props: WaveProps) {
    const id = useId();
    const guest = props.mode === 'guest';
    const [paused, setPaused] = useState(false);
    const label = paused ? 'Продолжить анимацию' : 'Приостановить анимацию';
    const paths = useWave(guest, paused, waveTarget(props));
    const initialPaths = useMemo(() => Array.from({ length: guest ? 25 : 30 }, (_, i) =>
        strand(guest, i, guest ? profiles.guest.spread : profiles.landing.spread, 0, 0)), [guest]);
    const center = guest ? 44 : 60;
    const height = guest ? 96 : 120;
    const nodes = guest ? [120, 360] : [100, 300, 500];

    return (
        <div className={guest ? 'relative mt-3' : 'relative'}>
            <svg aria-hidden="true" className={guest ? 'block h-24 w-full' : 'block h-24 w-full sm:h-28'}
                viewBox={`0 0 ${guest ? 480 : 600} ${height}`} preserveAspectRatio="none" fill="none">
                <defs>
                    <linearGradient id={id}>
                        <stop stopColor="#ff864b" stopOpacity=".08" />
                        <stop offset=".23" stopColor="#ff8745" />
                        <stop offset=".52" stopColor="#ffc28e" />
                        <stop offset=".78" stopColor="#ff7138" />
                        <stop offset="1" stopColor="#ff8d4c" stopOpacity=".06" />
                    </linearGradient>
                </defs>
                {!guest && Array.from({ length: 41 }, (_, i) => (
                    <path key={i} d={`M${i * 15} 5v110`} stroke="#fff" strokeDasharray="1 7" opacity=".14" />
                ))}
                <g ref={paths} stroke={`url(#${id})`} strokeWidth=".95">
                    {initialPaths.map((d, i) => (
                        <path key={i} opacity={guest ? 0.7 : 0.38 + i / 29 * 0.45} d={d} />
                    ))}
                </g>
                {nodes.map((x, i) => (
                    <g key={x}>
                        <path d={`M${x} ${center}V${height}`} stroke="#f39660" strokeDasharray="2 4" opacity=".5" />
                        <circle cx={x} cy={center} r={guest ? 7 : 8} fill="#211e1a" stroke="#f79961" />
                        <circle cx={x} cy={center} r="3" fill={guest || (props.phase ?? 0) > i ? '#ff985d' : '#ffe4cf'} />
                    </g>
                ))}
            </svg>
            <button type="button" aria-label={label} title={label} onClick={() => setPaused(value => !value)}
                className="absolute top-1 right-2 grid size-8 place-items-center rounded-full border bg-graphite text-ash hover:border-copper hover:text-copper motion-reduce:hidden">
                {paused ? <Play aria-hidden className="size-3.5" /> : <Pause aria-hidden className="size-3.5" />}
            </button>
        </div>
    );
});
