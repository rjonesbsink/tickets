/*
 *	Leaflet 0.7 -> 1.x compatibility shim.
 *
 *	This install carries a dozen vendored map plugins written against
 *	Leaflet 0.7. Rather than replace all of them at once, this restores the
 *	handful of names 1.x dropped that those plugins still reference. Load it
 *	immediately after leaflet.js and before any plugin.
 *
 *	Only the names actually used by the plugins in this tree are shimmed --
 *	this is deliberately not a general 0.7 emulation layer. Each entry below
 *	records who needs it, so it is obvious what can be deleted once a plugin
 *	is genuinely ported.
 */
(function (L) {
	'use strict';
	if (!L) {return;}

	//	L.Mixin.Events was the 0.7 way to make a class fire events; 1.x moved
	//	it to L.Evented. Checked against 1.9.4: the old name IS still defined
	//	there (it logs a deprecation warning when used as an `includes`), so
	//	js/Google.js and js/leaflet-openweathermap.js load unchanged and this
	//	branch is a no-op today. Kept only so those two keep working if a
	//	later Leaflet drops the name for real.
	if (!L.Mixin && L.Evented) {
		L.Mixin = {Events: L.Evented.prototype};
		}

	//	L.MultiPolygon / L.MultiPolyline were folded into L.Polygon and
	//	L.Polyline in 1.x, which now accept an array of rings directly. The
	//	constructor signature is compatible, so aliasing is enough.
	//
	//	Needed by: js/KML.js (and js/leaflet/KML.js)
	if (!L.MultiPolygon && L.Polygon) {L.MultiPolygon = L.Polygon;}
	if (!L.MultiPolyline && L.Polyline) {L.MultiPolyline = L.Polyline;}

	//	0.7 exposed the factory helpers in lower case as well. A few plugins
	//	call the lower-case form.
	if (!L.multiPolygon && L.MultiPolygon) {
		L.multiPolygon = function (latlngs, options) {return new L.MultiPolygon(latlngs, options);};
		}
	//	L.Polyline#spliceLatLngs was dropped in 1.x in favour of getLatLngs()/
	//	setLatLngs(). This restores the 0.7 signature on top of those, so the
	//	behaviour is identical rather than approximated.
	//
	//	Needed by: js/leaflet/leaflet-routing-machine.js:2964, reached only when
	//	a user drags a new waypoint onto a route line.
	if (L.Polyline && !L.Polyline.prototype.spliceLatLngs) {
		L.Polyline.prototype.spliceLatLngs = function () {
			var latlngs = this.getLatLngs();
			var removed = Array.prototype.splice.apply(latlngs, arguments);
			this.setLatLngs(latlngs);
			return removed;
			};
		}
	if (!L.multiPolyline && L.MultiPolyline) {
		L.multiPolyline = function (latlngs, options) {return new L.MultiPolyline(latlngs, options);};
		}
	}(typeof window !== 'undefined' ? window.L : undefined));
