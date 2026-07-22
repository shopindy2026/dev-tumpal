type Estimator = {
  check: (password: string, userInputs?: string[]) => { score: number };
};

let estimatorPromise: Promise<Estimator> | null = null;

export type PasswordStrength = {
  isWeak: boolean;
  score: number;
};

export async function evaluatePasswordStrength(password: string, userInputs: string[] = []): Promise<PasswordStrength | null> {
  if (!meetsPasswordBaseline(password)) {
    return null;
  }

  const inputs = userInputs
    .map((input) => input.trim())
    .filter((input) => input.length > 0);
  const result = (await passwordEstimator()).check(password, inputs);

  return {
    isWeak: result.score <= 2,
    score: result.score,
  };
}

export function meetsPasswordBaseline(password: string): boolean {
  return password.length >= 8
    && password.length <= 128
    && !/\s/u.test(password)
    && /\p{Lu}/u.test(password)
    && /\p{N}/u.test(password);
}

function passwordEstimator(): Promise<Estimator> {
  estimatorPromise ??= Promise.all([
    import('@zxcvbn-ts/core'),
    import('@zxcvbn-ts/language-common'),
  ]).then(([core, common]) => new core.ZxcvbnFactory({
    dictionary: common.dictionary,
    graphs: common.adjacencyGraphs,
  }));

  return estimatorPromise;
}
