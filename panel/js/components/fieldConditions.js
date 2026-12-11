/**
 * Conditional field visibility (v1.3 TASK-06) — the panel half.
 *
 * The server side existed for years: blueprints carry `if:` conditions,
 * Blueprint::isVisible() / filterConditionalFields() evaluate them, and the
 * save path STRIPS the value of any field whose condition is false. What
 * never existed was the panel evaluating the same conditions — every field
 * rendered, always. That mismatch is the whole module: hide what the server
 * would strip, using the same semantics, reactively.
 *
 * evaluate() mirrors modules/content/src/utils/condition-evaluator.php —
 * operators (=== !== > < >= <= in not_in), and:/or: groups, the list-any
 * fallback, empty condition = true, type-strict comparison. The PHP test
 * suite (ConditionEvaluatorTest, BlueprintConditionalFieldsTest) is the
 * contract table; tests/panelFieldConditions.test.js pins the parity.
 *
 * enhance() only toggles classes and the disabled attribute — it never
 * writes markup (same discipline as window.FormSections).
 *
 * This component is loaded after app.js helpers via the components glob.
 */
(() => {
	// Same precedence as the PHP parser: longest operator first, so
	// "not_in" is never read as "in" and ">=" never as ">".
	const OPERATORS = ["not_in", "===", "!==", ">=", "<=", "in", ">", "<"];

	/** Parse a condition's right-hand literal exactly like ConditionEvaluator::parseValue(). */
	function parseValue(text) {
		if (text === "true") return true;
		if (text === "false") return false;
		if (text === "null" || text === '""' || text === "''") return null;
		if (text.startsWith("[") && text.endsWith("]")) {
			try {
				const parsed = JSON.parse(text);
				if (Array.isArray(parsed)) return parsed;
			} catch (_e) {
				/* not a JSON list — fall through to string */
			}
		}
		const first = text[0];
		const last = text[text.length - 1];
		if ((first === '"' && last === '"') || (first === "'" && last === "'")) {
			return text.slice(1, -1);
		}
		if (/^-?\d+$/.test(text)) return parseInt(text, 10);
		if (/^-?\d+\.\d+$/.test(text)) return parseFloat(text);
		return text;
	}

	/** Split "field === value" like ConditionEvaluator::parseExpression(). */
	function parseExpression(expression) {
		const hit = findOperator(expression, true) || findOperator(expression, false);
		if (!hit) return null;
		const field = expression.slice(0, hit.pos).trim();
		const valueText = expression.slice(hit.pos + hit.op.length).trim();
		if (!field || !valueText) return null;
		return { field, operator: hit.op, value: parseValue(valueText) };
	}

	/** Find an operator; strict mode requires whitespace on both sides. */
	function findOperator(expression, strict) {
		for (const op of OPERATORS) {
			let pos = 0;
			while ((pos = expression.indexOf(op, pos)) !== -1) {
				const beforeOk = pos === 0 || expression[pos - 1] === " ";
				const after = pos + op.length;
				const afterOk = after === expression.length || expression[after] === " ";
				if (!strict || (beforeOk && afterOk)) return { op, pos };
				pos++;
			}
		}
		return null;
	}

	/** Strict comparisons; null never compares (matches the PHP cmpGt/cmpIn guards). */
	function compare(actual, operator, expected) {
		switch (operator) {
			case "===": return actual === expected;
			case "!==": return actual !== expected;
			case ">": return actual !== null && actual !== undefined && actual > expected;
			case "<": return actual !== null && actual !== undefined && actual < expected;
			case ">=": return actual !== null && actual !== undefined && actual >= expected;
			case "<=": return actual !== null && actual !== undefined && actual <= expected;
			case "in":
				return Array.isArray(expected)
					&& actual !== null && actual !== undefined
					&& expected.some((v) => v === actual);
			case "not_in":
				return !(Array.isArray(expected)
					&& actual !== null && actual !== undefined
					&& expected.some((v) => v === actual));
			default: return false;
		}
	}

	/** Evaluate one condition (string, {and:[...]}, {or:[...]}, list) against data. */
	function evaluate(condition, data) {
		if (typeof condition === "string") {
			const parsed = parseExpression(condition);
			if (!parsed) return false;
			return compare(
				Object.prototype.hasOwnProperty.call(data, parsed.field) ? data[parsed.field] : null,
				parsed.operator,
				parsed.value,
			);
		}
		if (condition && typeof condition === "object") {
			if (Array.isArray(condition.and)) return condition.and.every((c) => evaluate(c, data));
			if (Array.isArray(condition.or)) return condition.or.some((c) => evaluate(c, data));
			if (Object.prototype.hasOwnProperty.call(condition, "not")) return !evaluate(condition.not, data);
			// List fallback (PHP evaluateArrayCondition): any clause true wins,
			// an empty condition is true, an unparseable clause is false.
			const values = Object.values(condition);
			return values.length === 0
				|| values.some((clause) => evaluate(clause, data));
		}
		return false;
	}

	/**
	 * Read the form's current values the way the server will receive them,
	 * then cast them the way Blueprint::castForCondition() casts — a checked
	 * checkbox reads true, a number field's non-numeric string reads null.
	 * This is the parity half of the module: without it, the panel and the
	 * save-path strip disagree about what `=== true` means.
	 */
	function typedData(form, schema) {
		const data = {};
		for (const [name, def] of Object.entries(schema || {})) {
			if (!def || def.type === "section") continue;
			const control = fieldControl(form, name);
			if (!control) continue;
			if (control.type === "checkbox") {
				data[name] = control.checked;
			} else if (def.type === "number" || def.input === "number") {
				const raw = control.value;
				data[name] = raw === "" || raw === null ? null : numericOrNever(raw);
			} else {
				data[name] = control.value;
			}
		}
		return data;
	}

	/** PHP is_numeric() shape: a numeric string becomes int/float, anything else is not a number. */
	function numericOrNever(raw) {
		if (typeof raw !== "string") return raw;
		if (!/^[-+]?(?:\d+(\.\d*)?|\.\d+)([eE][-+]?\d+)?$/.test(raw.trim())) return null;
		return Number(raw.trim());
	}

	/**
	 * Element id lookup. CSS.escape exists in the browsers the panel ships
	 * for but not in this jsdom; the local escape keeps the component testable
	 * and cannot throw on any id the panel renders ("field-" + blueprint name).
	 */
	function byId(root, id) {
		return root.querySelector(`#${id.replace(/[^\w-]/g, (c) => `\\${c}`)}`);
	}

	function fieldControl(form, name) {
		return byId(form, `field-${name}`);
	}

	/** The wrapper that disappears: the translation row if present, else the field div. */
	function fieldWrapper(form, name) {
		const control = fieldControl(form, name);
		if (!control) return null;
		return control.closest(".field-row") || control.closest(".form-field") || control;
	}

	/**
	 * Wire conditional fields on a rendered form: hide what evaluates false,
	 * disable its control (FormData skips it — the server would strip it
	 * anyway), re-evaluate on every input/change. Values are kept, not
	 * cleared: re-showing a field restores what was typed.
	 */
	function enhance(form, schema) {
		if (!form || !schema) return;
		const conditional = Object.entries(schema).filter(([name, def]) => def && def.if && fieldWrapper(form, name));
		if (conditional.length === 0) return;

		const apply = () => {
			const data = typedData(form, schema);
			for (const [name, def] of conditional) {
				const visible = evaluate(def.if, data);
				const wrapper = fieldWrapper(form, name);
				wrapper.classList.toggle("is-hidden", !visible);
				const control = fieldControl(form, name);
				if (control) control.disabled = !visible;
				if (!visible) wrapper.setAttribute("aria-hidden", "true");
				else wrapper.removeAttribute("aria-hidden");
			}
		};

		form.addEventListener("input", apply);
		form.addEventListener("change", apply);
		apply();
	}

	window.FieldConditions = { evaluate, enhance };
})();
