// Aceternity UI: https://ui.aceternity.com/components/background-ripple-effect
import { cn } from '@/lib/utils';
import { useState, type CSSProperties } from 'react';

export const BackgroundRippleEffect = ({ rows = 18, cols = 40, cellSize = 56 }) => {
    const [clicked, setClicked] = useState<{ row: number; col: number } | null>(null);
    const [rippleKey, setRippleKey] = useState(0);

    return (
        <div aria-hidden="true" className="absolute inset-0 overflow-hidden [mask-image:radial-gradient(ellipse_at_center,white_30%,transparent_80%)]">
            <div
                key={rippleKey}
                className="absolute top-0 left-1/2 grid -translate-x-1/2"
                style={{ gridTemplateColumns: `repeat(${cols}, ${cellSize}px)`, gridTemplateRows: `repeat(${rows}, ${cellSize}px)` }}
            >
                {Array.from({ length: rows * cols }, (_, index) => {
                    const row = Math.floor(index / cols);
                    const col = index % cols;
                    const distance = clicked ? Math.hypot(clicked.row - row, clicked.col - col) : 0;
                    return (
                        <div
                            key={index}
                            className={cn(
                                'border-[0.5px] border-neutral-400 bg-neutral-100 opacity-40 transition duration-150 hover:bg-brand/40 hover:opacity-80',
                                clicked && 'animate-cell-ripple',
                            )}
                            style={clicked ? ({ '--delay': `${distance * 55}ms`, '--duration': `${200 + distance * 80}ms` } as CSSProperties) : undefined}
                            onClick={() => {
                                setClicked({ row, col });
                                setRippleKey((key) => key + 1);
                            }}
                        />
                    );
                })}
            </div>
        </div>
    );
};
