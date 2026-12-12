/**
 * GODFILE-22 stage 4 — Form Data Payload (issue #179).
 *
 * The two pure payload helpers the Globals area carried — misplaced: they
 * belong to the entry/page save path, not the globals cards. nestStructureInput
 * folds one structure input (field[idx].sub) into a block list;
 * assembleFormDataPayload assembles a whole FormData payload with structure
 * fields nested into real arrays (the E32 transport contract, QUALITY-52 wave
 * A). Both are pure — no ctx deps, no DOM — and the panelFormPayload spec has
 * always run them for real; this cut only gives them their own home.
 *
 * The Globals region (components/globalsArea.js) no longer carries them; the
 * page-editor save (app.js savePage) and initEntryActions read
 * assembleFormDataPayload bare, resolved through this publication at call
 * time. nestStructureInput stays module-internal (assembleFormDataPayload is
 * its only caller).
 */
(() => {

	/**
	 * Nest one structure input (field[idx].sub) into the payload's block
	 * list. Returns whether the key was a structure input.
	 */
	function nestStructureInput(data, structureKeys, key, value) {
		const m = key.match(/^([a-z0-9_]+)\[(\d+)\]\.([a-z0-9_]+)$/i);
		if (!m) return false;
		const [, field, index, sub] = m;
		const i = Number(index);
		data[field] = data[field] || [];
		data[field][i] = data[field][i] || {};
		data[field][i][sub] = value;
		structureKeys.add(field);
		return true;
	}

	/**
	 * Assemble a form payload from FormData, nesting structure-field inputs.
	 *
	 * Structure inputs are named field[idx].sub; FormData flattens them into
	 * literal bracket keys, and PHP's form parser collapses those to one string
	 * per index (measured: nav_items[0].label + nav_items[0].url arrived as
	 * nav_items = ['/'], so every block failed "must be a block of fields" —
	 * QUALITY-52 wave A, page-editor save job). Nesting them here sends the
	 * blocks as a real array: api.post JSON-stringifies non-scalars and the
	 * endpoints decode — the E32 transport contract. Empty blocks are dropped,
	 * the rule the globals card has always applied. Everything else keeps
	 * FormData's exact semantics (same entries, same values, same order).
	 */
	function assembleFormDataPayload(formData) {
		const data = {};
		const structureKeys = new Set();
		for (const [key, value] of formData.entries()) {
			if (nestStructureInput(data, structureKeys, key, value)) continue;
			if (key.endsWith("[]")) {
				const baseKey = key.slice(0, -2);
				if (!Array.isArray(data[baseKey])) data[baseKey] = [];
				data[baseKey].push(value);
			} else if (Object.hasOwn(data, key)) {
				// Duplicate keys (shouldn't happen with FormData but be safe)
				if (!Array.isArray(data[key])) data[key] = [data[key]];
				data[key].push(value);
			} else {
				data[key] = value;
			}
		}
		for (const key of structureKeys) {
			data[key] = data[key].filter((block) =>
				block && Object.values(block).some((v) => String(v ?? "").trim() !== "")
			);
		}
		return data;
	}
	// The publication — app.js reads it bare at call time (savePage,
	// initEntryActions).
	window.assembleFormDataPayload = assembleFormDataPayload;
})();
