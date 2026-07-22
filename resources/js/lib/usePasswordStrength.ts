import { useEffect, useMemo, useState } from 'react';
import { evaluatePasswordStrength, meetsPasswordBaseline } from './passwordStrength';

export function usePasswordStrength(password: string, userInputs: string[] = []): boolean {
  const [isWeak, setIsWeak] = useState(false);
  const userInputsKey = useMemo(() => JSON.stringify(userInputs), [userInputs]);

  useEffect(() => {
    let active = true;

    if (!meetsPasswordBaseline(password)) {
      setIsWeak(false);

      return () => {
        active = false;
      };
    }

    const timeout = window.setTimeout(() => {
      void evaluatePasswordStrength(password, JSON.parse(userInputsKey) as string[])
        .then((strength) => {
          if (active) {
            setIsWeak(strength?.isWeak === true);
          }
        });
    }, 180);

    return () => {
      active = false;
      window.clearTimeout(timeout);
    };
  }, [password, userInputsKey]);

  return isWeak;
}
