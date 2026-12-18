/*
 * Editor bridge (audit A21). Loaded in the block editor only on a translation.
 * Block plugins put text into save() that is not in the block's attributes (attribute defaults,
 * __() strings, dates). After we translate the stored HTML, save(attributes) no longer matches it,
 * the editor marks the block invalid and block recovery rebuilds it in the source language.
 * The bridge aligns the source post and this translation block by block into a map
 * source text -> translated text, and applies it with the official filters
 * blocks.getBlockAttributes and blocks.getSaveElement.
 *
 * Do not change without the editor check:
 * - The save element is rendered exactly once inside Translated; twice breaks useInnerBlocksProps.save / innerBlocksPropsProvider.
 * - String.replace always uses a replacement function because translations can contain $& or $1.
 * - Filters run at priority 999, after block plugins' own filters.
 * - getBlockAttributes keeps translated attributes only if the block is then valid or was already invalid; never make a valid block invalid.
 * - align() returns an empty map unless source and translation have the same block count and names; never guess partial alignment.
 * - Text nodes are mapped, and attribute values that are an exact or URL-encoded (several words only) copy of a text of the SAME block's HTML; the server does exactly the same in ptai_sync_attribute_copies, so change both together. Comments, script and style are skipped.
 * - No requests are sent; existing translations are fixed without retranslating.
 *
 * Tried and failed:
 * - Writing block defaults on the server before translation missed save()-generated text (__() strings, dates); most defaults exist only in JavaScript, and Spectra recovery on the owner's French page restored English on save.
 * - Translating only HTML made blocks invalid because save(attributes) rebuilds source text; translating only attributes missed defaults and __() text.
 * - Per-block or per-plugin rules (WPML XML, AutoPoly) do not scale to every block plugin; the owner requires one rule for all blocks.
 * - Before A13, a global sequential str_replace across the document translated text twice and wrote into URLs, classes and other blocks.
 * - Attribute copies matched against the whole page's map (2026-12-06): placeholder="John Doe" and aria-label="Posts" took texts of other blocks while the server (same block only) left them, so uagb/forms-name and a core/group became invalid. The scope must match the server's.
 *
 * How to check a change: run the editor check in tests/README.md; lost_on_save must stay 0, invalid must not rise, on the 15-plugin compatibility set. Break the bridge on purpose to confirm the old numbers return.
 */
(function (wp) {
	var NS = 'polytranslate-ai/editor-bridge';
	var map = new Map(); // key(source text) -> translated text
	var textarea = document.createElement('textarea');
	var changed = false;

	// Same text whatever the spacing (AI engines may add or drop a space before punctuation).
	function key(text) { return text.replace(/\s+/g, ' ').replace(/\s+([:;!?,.])/g, '$1').trim(); }
	function decode(html) { if (html.indexOf('&') < 0) return html; textarea.innerHTML = html; return textarea.value; }
	function escape(text) { return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
	function escapeAttr(text) { return escape(text).replace(/"/g, '&quot;'); }
	function translate(text) { return map.get(key(text)); }
	function hasLetter(text) { return /\p{L}/u.test(text); }

	// Every block of a parsed post, inner blocks included, in document order (skip blockName null but still walk its innerBlocks).
	function flatten(blocks, list) {
		blocks.forEach(function (block) {
			if (block.blockName) list.push(block);
			flatten(block.innerBlocks || [], list);
		});
		return list;
	}

	// Visible text nodes of an HTML fragment, trimmed, empty ones skipped.
	function texts(html) {
		var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
		var walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
		var list = [];
		var node;
		while ((node = walker.nextNode())) {
			var text = node.nodeValue.trim();
			if (text) list.push(text);
		}
		return list;
	}

	// String leaves of a block's attributes (objects and arrays walked), in order.
	function strings(value, list) {
		if (typeof value === 'string') list.push(value);
		else if (Array.isArray(value)) value.forEach(function (item) { strings(item, list); });
		else if (value && typeof value === 'object') Object.keys(value).forEach(function (k) { strings(value[k], list); });
		return list;
	}

	// Pairs two lists of the same length: a changed text that has a letter is a translation.
	function pair(from, to, result) {
		if (from.length !== to.length) return;
		from.forEach(function (text, i) {
			if (text !== to[i] && hasLetter(text)) result.set(key(text), to[i].trim());
		});
	}

	// source text -> translation, from the source post and the translation, block by block (same blocks in the same order, else nothing).
	function align(source, target) {
		var parse = wp.blockSerializationDefaultParser.parse;
		var from = flatten(parse(source), []);
		var to = flatten(parse(target), []);
		var result = new Map();
		if (from.length !== to.length) return result;
		from.forEach(function (block, i) {
			if (block.blockName !== to[i].blockName) return;
			pair(texts(block.innerHTML), texts(to[i].innerHTML), result);
			pair(strings(block.attrs, []), strings(to[i].attrs, []), result);
		});
		return result;
	}

	// Text between tags (not comments, scripts or styles) that is a source text gets its translation.
	// A replacement function is used on purpose: a translation can contain "$&" or "$'".
	function translateHtml(html) {
		var parts = html.split(/(<!--[\s\S]*?-->|<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>|<[^>]*>)/);
		// Attribute copies are mapped only for texts of this same block's HTML, as the server does (ptai_sync_attribute_copies):
		// with the whole page's map, a value like placeholder="John Doe" took a text from another block.
		var own = new Map();
		parts.forEach(function (part, i) {
			var translation = i % 2 || !part.trim() ? null : translate(decode(part));
			if (translation) own.set(key(decode(part)), translation);
		});
		return parts.map(function (part, i) {
			if (i % 2) {
				if (!own.size || part.charAt(0) !== '<' || part.indexOf('<!--') === 0 || /^<(script|style)\b/i.test(part)) return part;
				return part.replace(/(\s[a-zA-Z_:][-\w:.]*=")([^"]*)"/g, function (match, prefix, raw) {
					var value = decode(raw);
					var translation = own.get(key(value));
					if (translation && value.trim() === value) return prefix + escapeAttr(translation) + '"';
					if (value.indexOf('%') >= 0 || value.indexOf('+') >= 0) {
						var newValue = value;
						own.forEach(function (translated, source) {
							var enc = encodeURIComponent(source);
							// Skip when the encoded translation is already there (save() built the link from translated attributes).
							if (enc !== source && /\s/.test(source) && newValue.indexOf(enc) >= 0 && newValue.indexOf(encodeURIComponent(translated)) < 0) newValue = newValue.split(enc).join(encodeURIComponent(translated));
						});
						if (newValue !== value) return prefix + escapeAttr(newValue) + '"';
					}
					return match;
				});
			}
			if (!part.trim()) return part;
			var translation = translate(decode(part));
			return translation ? part.replace(part.trim(), function () { return escape(translation); }) : part;
		}).join('');
	}

	// Renders the block's save() element once and returns its HTML with the source texts translated.
	// It must render exactly once, inside its own render: rendering the element twice, or earlier in the filter,
	// makes InnerBlocks.Content read the wrong inner blocks.
	function Translated(props) {
		var html;
		try { html = wp.element.renderToString(props.element); } catch (e) { return props.element; }
		return wp.element.createElement(wp.element.RawHTML, null, translateHtml(html));
	}

	// Filter blocks.getSaveElement.
	function saveElement(element) {
		return map.size && wp.element.isValidElement(element) ? wp.element.createElement(Translated, { element: element }) : element;
	}

	// A source text in the attributes becomes its translation when that translation is in the block's own HTML.
	function translateStrings(value, html) {
		if (typeof value === 'string') {
			var translation = translate(value);
			if (translation && html.indexOf(translation) >= 0) {
				changed = true;
				return value.replace(value.trim(), function () { return translation; });
			}
			return value;
		}
		if (Array.isArray(value)) return value.map(function (item) { return translateStrings(item, html); });
		if (value && typeof value === 'object' && value.constructor === Object) {
			var copy = {};
			Object.keys(value).forEach(function (k) { copy[k] = translateStrings(value[k], html); });
			return copy;
		}
		return value;
	}

	// Filter blocks.getBlockAttributes. Kept only if the block is then valid, or was not valid before either
	// (then the translated attributes are what recovery rebuilds from).
	function blockAttributes(attributes, blockType, innerHTML) {
		if (!map.size || !innerHTML) return attributes;
		changed = false;
		var translated = translateStrings(attributes, innerHTML);
		if (!changed) return attributes;
		try {
			if (wp.blocks.isValidBlockContent(blockType, translated, innerHTML)) return translated;
			if (wp.blocks.isValidBlockContent(blockType, attributes, innerHTML)) return attributes;
			return translated;
		} catch (e) { return attributes; }
	}

	window.ptaiEditorBridge = {
		// Returns the number of texts in the map; the filters are added only when there is one.
		start: function (source, target) {
			this.stop();
			map = align(source, target);
			if (!map.size) return 0;
			// Priority 999: after every block plugin's own filters, so the bridge wraps the final save element.
			wp.hooks.addFilter('blocks.getBlockAttributes', NS, blockAttributes, 999);
			wp.hooks.addFilter('blocks.getSaveElement', NS, saveElement, 999);
			return map.size;
		},
		stop: function () {
			wp.hooks.removeFilter('blocks.getBlockAttributes', NS);
			wp.hooks.removeFilter('blocks.getSaveElement', NS);
			map = new Map();
		},
	};

	// Data printed by includes/editor-bridge.php (absent in the editor check, which calls start() itself).
	var data = window.ptaiEditorBridgeData;
	if (data && data.source && data.target) window.ptaiEditorBridge.start(data.source, data.target);
})(window.wp);
