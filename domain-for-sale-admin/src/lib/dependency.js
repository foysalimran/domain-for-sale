/**
 * Port of the options-framework field dependency engine.
 *
 * Field config shape: dependency = [keys, operators, values] where each part
 * may be "|"-separated to express multiple AND-ed conditions, e.g.
 *   ["a|b", "==|==", "true|v2"]
 *   ["sale_method", "any", "make_offer,accepting_bids"]
 */

export function isTruthy(v) {
  return v === true || v === 1 || v === "1" || v === "true" || v === "on";
}

function toArray(v) {
  if (Array.isArray(v)) return v.map(String);
  if (v === undefined || v === null || v === "") return [];
  return [String(v)];
}

function evalCondition(current, operator, expected) {
  switch (operator) {
    case "any": {
      const want = String(expected).split(",").map((s) => s.trim());
      const have = toArray(current);
      return want.some((w) => have.includes(w));
    }
    case "not-any": {
      const want = String(expected).split(",").map((s) => s.trim());
      const have = toArray(current);
      return !want.some((w) => have.includes(w));
    }
    // "Nothing meaningful entered" — covers unset, blank, and a numeric zero,
    // so a price field reads as empty whether it holds "" or "0".
    case "empty":
      return current === undefined || current === null || current === "" ||
        Number(current) === 0;
    case "not-empty":
      return !(current === undefined || current === null || current === "" ||
        Number(current) === 0);
    case "!=":
      if (expected === "true") return !isTruthy(current);
      if (expected === "false") return isTruthy(current);
      return String(current ?? "") !== String(expected);
    case ">=":
      return parseFloat(current) >= parseFloat(expected);
    case "<=":
      return parseFloat(current) <= parseFloat(expected);
    case ">":
      return parseFloat(current) > parseFloat(expected);
    case "<":
      return parseFloat(current) < parseFloat(expected);
    case "==":
    case "=":
    default:
      if (expected === "true") return isTruthy(current);
      if (expected === "false") return !isTruthy(current);
      return String(current ?? "") === String(expected);
  }
}

/**
 * Returns true when a field should be visible given the current values.
 */
export function isVisible(dependency, values) {
  if (!dependency || !Array.isArray(dependency) || dependency.length < 3) {
    return true;
  }

  const keys = String(dependency[0]).split("|");
  const ops = String(dependency[1]).split("|");
  const vals = String(dependency[2]).split("|");

  for (let i = 0; i < keys.length; i++) {
    const key = keys[i].trim();
    const op = (ops[i] ?? ops[0] ?? "==").trim();
    const expected = (vals[i] ?? "").trim();
    if (!evalCondition(values[key], op, expected)) {
      return false;
    }
  }
  return true;
}
