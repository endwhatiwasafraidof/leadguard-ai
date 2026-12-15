export function QuotaProgress({ used, limit }: { used: number; limit: number }) {
    return (
        <progress aria-label="Использование квоты" value={Math.min(used, limit)} max={Math.max(1, limit)}
            className="block h-2 w-full overflow-hidden rounded-full border-0 bg-line accent-copper [&::-webkit-progress-bar]:bg-line [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-copper [&::-moz-progress-bar]:bg-copper" />
    );
}
