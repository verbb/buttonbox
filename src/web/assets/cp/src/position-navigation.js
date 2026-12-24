// Whether moving along rows and columns alone reaches every enabled cell.
function isConnected(columns, disabled) {
    const enabled = [...disabled.keys()].filter((index) => !disabled[index]);
    const reached = new Set(enabled.slice(0, 1));
    // Cells added here are visited in turn.
    for (const cell of reached) {
        enabled.filter((index) => index % columns === cell % columns || Math.floor(index / columns) === Math.floor(cell / columns)).forEach((index) => reached.add(index));
    }
    return reached.size === enabled.length;
}

// Keep disabled cells in the geometry and move along the requested axis without wrapping.
// When disabled cells cut others off, left and right carry on through the rows, so every enabled cell can be reached.
export function positionTarget(current, columns, disabled, key) {
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns }[key];
    if (!step || current < 0) return current;
    const staysInRow = (key === 'ArrowLeft' || key === 'ArrowRight') && isConnected(columns, disabled);
    for (let target = current + step; target >= 0 && target < disabled.length; target += step) {
        if (staysInRow && Math.floor(target / columns) !== Math.floor(current / columns)) break;
        if (!disabled[target]) return target;
    }
    return current;
}
