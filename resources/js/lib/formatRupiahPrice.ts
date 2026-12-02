const RUPIAH_NUMBER = new Intl.NumberFormat('id-ID');

/** Rupiah tanpa desimal; string digit diformat sebagai BigInt agar digit besar tetap presisi. */
export function formatRupiahPrice(amount: number | string): string {
    if (typeof amount === 'string') {
        if (!/^\d+$/.test(amount)) return 'Rp 0';

        return `Rp ${RUPIAH_NUMBER.format(BigInt(amount))}`;
    }

    if (!Number.isFinite(amount) || amount < 0) return 'Rp 0';

    return `Rp ${RUPIAH_NUMBER.format(amount)}`;
}
