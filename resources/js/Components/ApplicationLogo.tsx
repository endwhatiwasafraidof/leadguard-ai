import type { SVGAttributes } from 'react';

export function ApplicationLogo(props: SVGAttributes<SVGElement>) {
    return <svg {...props} viewBox="0 0 240 40" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="LeadGuard AI">
        <path d="M20 2 36 8v12c0 9-8 15-16 18C12 35 4 29 4 20V8Z" fill="#059669" />
        <path d="M12 12h16v11H19l-5 4v-4h-2Z" fill="white" />
        <path d="m16 17 3 3 6-6" fill="none" stroke="#059669" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
        <text x="48" y="27" fill="currentColor" fontFamily="Inter, sans-serif" fontSize="23" fontWeight="650" letterSpacing="-0.7">LeadGuard <tspan fill="#059669">AI</tspan></text>
    </svg>;
}
