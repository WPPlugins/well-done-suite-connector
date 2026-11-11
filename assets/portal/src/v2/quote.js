/** Net, VAT and the total. VAT is 20% unless the quote says otherwise. */
export function quoteTotals(lines, vatRate = 0.2) {
  const net = lines.reduce((sum, line) => sum + line.qty * line.price, 0);
  const vat = Math.round(net * vatRate * 100) / 100;
  const total = Math.round((net + vat) * 100) / 100;
  return { net, vat, total };
}

export function money(value) {
  return `£${value.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
