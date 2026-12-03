export interface BarcodeSvgBars {
    bars: { x: number; width: number }[];
    totalWidth: number;
}

export const buildBarcodeSvgBars = (code: string): BarcodeSvgBars => {
    const bars: { x: number; width: number }[] = [];
    let currentX = 10;

    currentX += 4;

    bars.push({ x: currentX, width: 2.5 });
    currentX += 4;
    bars.push({ x: currentX, width: 1.5 });
    currentX += 3;

    for (let i = 0; i < code.length; i++) {
        const charCode = code.charCodeAt(i);
        const w1 = ((charCode * 3) % 4) + 1.2;
        const w2 = ((charCode * 7) % 3) + 1;
        const w3 = ((charCode * 5) % 4) + 1.2;

        bars.push({ x: currentX, width: w1 });
        currentX += w1 + 1.5;
        bars.push({ x: currentX, width: w2 });
        currentX += w2 + 2;
        bars.push({ x: currentX, width: w3 });
        currentX += w3 + 1.8;
    }

    bars.push({ x: currentX, width: 3 });
    currentX += 4.5;
    bars.push({ x: currentX, width: 1.5 });
    currentX += 3;
    bars.push({ x: currentX, width: 2.5 });
    currentX += 10;

    return { bars, totalWidth: currentX };
};
