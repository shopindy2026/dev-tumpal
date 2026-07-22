import { formatIdr } from '../../utils/money';

export function Money({ amount }: { amount: number }) {
  return <span>{formatIdr(amount)}</span>;
}
