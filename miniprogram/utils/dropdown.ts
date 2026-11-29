export interface SelectAnchor { left: number; top: number; width: number; height: number }

// 贴着触发控件展开，底部空间不足时向上展开，不使用底部抽屉。
export function dropdownLayout(anchor: SelectAnchor, count: number, width: number, height: number, safeTop = 0) {
    const margin = 12, gap = 4, desired = Math.min(Math.max(count, 1) * 44, 264);
    const below = Math.max(0, height - margin - anchor.top - anchor.height - gap);
    const above = Math.max(0, anchor.top - Math.max(margin, safeTop) - gap);
    const up = below < desired && above > below;
    const menuHeight = Math.min(desired, up ? above : below);
    const menuWidth = Math.min(Math.max(anchor.width, 120), width - margin * 2);
    return { left: Math.max(margin, Math.min(anchor.left, width - margin - menuWidth)),
        top: up ? anchor.top - gap - menuHeight : anchor.top + anchor.height + gap,
        width: menuWidth, height: menuHeight, up };
}
