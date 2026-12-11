import { useId, type SVGAttributes } from 'react';

export function ApplicationLogo({ variant = 'light', ...props }: SVGAttributes<SVGElement> & { variant?: 'dark' | 'light' }) {
    const gradientId = useId();
    const dark = variant === 'dark';
    return <svg {...props} viewBox="0 0 224 40" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="LeadGuard AI">
        <defs><linearGradient id={gradientId} x1="0" y1="0" x2="1" y2="1"><stop stopColor="#F97316" /><stop offset="1" stopColor="#EA580C" /></linearGradient></defs>
        <g transform="translate(0 4)" strokeLinejoin="round">
            <path d="M3 8 16 1l13 7v16l-13 7-6-7H3Z" fill={dark ? '#18181b' : '#fafafa'} stroke={dark ? '#d4d4d8' : '#27272a'} strokeWidth="1.6" />
            <path d="m3 8 13 7 13-7M16 15v16" fill="none" stroke={dark ? '#52525b' : '#a1a1aa'} strokeWidth="1.2" />
            <path d="m11 10 12 6-7 4 5 7-12-9 7-4Z" fill={`url(#${gradientId})`} />
        </g>
        <text x="43" y="27" fill={dark ? '#fafafa' : '#18181b'} fontFamily="Inter Variable, Inter, sans-serif" fontSize="23" fontWeight="650" letterSpacing="-0.9">LeadGuard</text>
        <rect x="179" y="10" width="31" height="22" rx="5" fill={dark ? '#27190f' : '#fff7ed'} stroke={dark ? '#7c2d12' : '#fed7aa'} />
        <text x="194.5" y="25" textAnchor="middle" fill={dark ? '#fdba74' : '#c2410c'} fontFamily="Inter Variable, Inter, sans-serif" fontSize="11" fontWeight="700">AI</text>
    </svg>;
}
