/* Panneau tablette du plugin « repas » (v1) */
(function () {
  'use strict'

  var API = 'plugins/repas/core/ajax/repas.ajax.php'
  var root = document.getElementById('rp-root')
  if (!root) return

  var S = {
    tab: 'jour',
    offset: 0,
    data: null,
    open: {},
    editRecette: null,
    editStock: null,
    filtre: '',
    filtreAvis: 'toutes',
    filtreType: 'tous'
  }

  var MATERIEL = { four: 'Four', plaques: 'Plaques', micro_ondes: 'Micro-ondes', airfryer: 'Airfryer', vapeur: 'Cuiseur vapeur', cookeo: 'Cookeo' }
  var LIEUX = { frigo: 'Frigo', congelateur: 'Congélateur', placard: 'Placard' }
  var UNITES = ['u', 'g', 'kg', 'ml', 'cl', 'l', 'tranche', 'part', 'sachet', 'boite']
  var MOMENTS = { tous: 'Midi et soir', midi: 'Midi uniquement', soir: 'Soir uniquement' }

  /* ---------- outils ---------- */
  function esc(s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    })
  }
  function num(n) {
    var v = Math.round(parseFloat(n) * 100) / 100
    return isNaN(v) ? '' : String(v).replace('.', ',')
  }
  function alerte(msg, level) {
    if (window.jeedomUtils && jeedomUtils.showAlert) {
      jeedomUtils.showAlert({ message: msg, level: level || 'danger' })
    } else if ($.fn.showAlert) {
      $('#div_alert').showAlert({ message: msg, level: level || 'danger' })
    }
  }
  function confirmer(msg, cb) {
    if (window.jeeDialog && jeeDialog.confirm) {
      jeeDialog.confirm(msg, function (ok) { if (ok) cb() })
    } else if (window.bootbox) {
      bootbox.confirm(msg, function (ok) { if (ok) cb() })
    } else if (window.confirm(msg)) {
      cb()
    }
  }
  function api(action, params) {
    return new Promise(function (resolve, reject) {
      $.ajax({
        type: 'POST',
        url: API,
        data: $.extend({ action: action }, params || {}),
        dataType: 'json',
        global: false,
        error: function () { alerte('Erreur de communication avec Jeedom'); reject() },
        success: function (d) {
          if (d.state != 'ok') { alerte(d.result); reject(d.result); return }
          resolve(d.result)
        }
      })
    })
  }
  /** Demande à l'IA en tâche de fond : lancée, puis suivie toutes les 3 s (une IA locale peut mettre plusieurs minutes) */
  var QUOI = { proposer: 'Propositions de recettes', adapter: 'Adaptation de la recette', verifier: 'Vérification de la recette', tester: 'Test', semaine: 'Menu de la semaine', courses: 'Relecture des courses', sauces: 'Recettes reliées aux sauces' }
  var PHASES = {
    attente: ['hourglass-start', 'Démarrage…'],
    web: ['search', 'Cherche des recettes sur le web…'],
    lecture: ['book-reader', 'Lit ta demande (régime, plan, goûts)…'],
    reflexion: ['brain', 'Réfléchit…'],
    ecriture: ['pen-nib', 'Écrit la réponse…'],
    verification: ['clipboard-check', 'Réponse reçue, le plugin vérifie le plan…']
  }
  function duree(s) { s = parseInt(s, 10) || 0; return s < 60 ? s + ' s' : Math.floor(s / 60) + ' min ' + ('0' + (s % 60)).slice(-2) }
  /** Fenêtre en bas de l'écran : ce que fait l'IA pendant qu'on attend */
  function suiviIA(quoi, e) {
    var box = document.getElementById('rp-ia-live')
    if (!e) { if (box) box.remove(); return }
    if (!box) {
      box = document.createElement('div')
      box.id = 'rp-ia-live'
      box.style.cssText = 'position:fixed;right:12px;bottom:12px;z-index:9999;width:min(460px,calc(100vw - 24px));background:#1f2937;color:#e5e7eb;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.4);padding:10px 12px;font-size:13px;line-height:1.35'
      document.body.appendChild(box)
    }
    var pr = e.progres || {}
    var ph = PHASES[pr.phase || (e.etat === 'attente' ? 'attente' : 'lecture')] || PHASES.lecture
    var h = '<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px"><i class="fas fa-spinner fa-spin"></i><b style="flex:1">' + esc(e.ia || 'IA') + ' · ' + esc(QUOI[quoi] || '') + '</b><span>' + duree(e.depuis) + ' / ' + duree(e.delai) + '</span></div>'
    h += '<div style="height:4px;background:#374151;border-radius:2px;overflow:hidden;margin-bottom:6px"><div style="height:4px;background:#3b82f6;width:' + Math.min(100, Math.round(100 * (e.depuis || 0) / (e.delai || 1))) + '%"></div></div>'
    h += '<div><i class="fas fa-' + ph[0] + '"></i> ' + ph[1]
    if (pr.nb_reflexion) h += ' <span style="opacity:.7">(' + pr.nb_reflexion + ' caractères de réflexion)</span>'
    if (pr.nb) h += ' <span style="opacity:.7">(' + pr.nb + ' caractères écrits)</span>'
    h += '</div>'
    var extrait = pr.phase === 'reflexion' ? pr.reflexion : pr.texte
    if (pr.phase === 'web' && pr.texte) { h = h.replace('Cherche des recettes sur le web…', esc(pr.texte)); extrait = '' }
    if (extrait) h += '<div style="margin-top:6px;max-height:110px;overflow:hidden;white-space:pre-wrap;font-family:monospace;font-size:11px;opacity:.8;background:#111827;padding:6px;border-radius:6px;display:flex;flex-direction:column-reverse"><div>' + esc(extrait) + '</div></div>'
    if (!e.flux && !pr.phase) h += '<div style="margin-top:4px;opacity:.6;font-size:11px">' + (e.etat === 'attente' ? 'En file d\'attente…' : 'L\'IA travaille, la réponse arrive d\'un bloc.') + '</div>'
    h += '<div style="margin-top:4px;opacity:.6;font-size:11px">Tu peux continuer à utiliser le panneau, ou le fermer : l\'IA continue sur Jeedom.</div>'
    box.innerHTML = h
  }
  function apiIA(quoi, params) {
    return api('iaLancer', { quoi: quoi, params: JSON.stringify(params || {}) }).then(function (tache) {
      return suivreTache(quoi, tache)
    })
  }
  // v12.3 : la demande continue sur Jeedom même si le panneau est fermé ; à la réouverture, on reprend son suivi
  S.suivies = S.suivies || {}
  function reprendreTaches(liste) {
    ;(liste || []).forEach(function (t) {
      if (S.suivies[t.id]) return
      var quoi = t.action === 'nuit' ? 'semaine' : t.action
      suivreTache(quoi, t.id).then(function (res) {
        if (quoi === 'adapter' && res) {
          // adaptation finie pendant que le panneau était fermé : on rouvre la recette adaptée
          var ex = t.recette_id ? (S.data.recettes || []).filter(function (r) { return String(r.id) === String(t.recette_id) })[0] : null
          S.tab = 'recettes'
          S.editRecette = Object.assign({}, res, { id: t.recette_id || undefined, origine: ex ? ex.origine : 'claude' })
          S.noteIA = res
          alerte('Adaptation terminée : relis-la puis enregistre', 'success')
          render(); return
        }
        var msg = { proposer: 'Propositions prêtes : à voir dans Recettes', semaine: 'Menu de la semaine prêt', courses: 'Liste de courses relue', verifier: 'Vérification terminée', adapter: 'Adaptation terminée (rouvre la recette pour la voir si elle n\'est pas affichée)', tester: 'Test terminé' }
        alerte(msg[quoi] || 'Demande à l\'IA terminée', 'success')
        return load()
      }, function () {})
    })
  }
  function suivreTache(quoi, tache) {
    S.suivies[tache] = 1
    {
      suiviIA(quoi, { etat: 'attente', depuis: 0, delai: 0, ia: (S.data.claude || {}).nom })
      return new Promise(function (resolve, reject) {
        function suivre() {
          $.ajax({
            type: 'POST', url: API, data: { action: 'iaEtat', tache: tache }, dataType: 'json', global: false,
            error: function () { setTimeout(suivre, 5000) }, // Jeedom occupé : on réessaie
            success: function (d) {
              if (d.state != 'ok') { delete S.suivies[tache]; suiviIA(quoi, null); alerte(d.result); reject(d.result); return }
              var e = d.result
              if (e.etat === 'fini') { delete S.suivies[tache]; suiviIA(quoi, null); resolve(e.resultat); return }
              if (e.etat === 'erreur') { delete S.suivies[tache]; suiviIA(quoi, null); alerte(e.message); reject(e.message); return }
              suiviIA(quoi, e)
              setTimeout(suivre, 2000)
            }
          })
        }
        setTimeout(suivre, 1500)
      })
    }
  }
  function load() {
    return api('getAll', { offset: S.offset }).then(function (d) {
      S.data = d
      // propositions de la nuit : ajoutées à la liste (gardées côté Jeedom jusqu'à ce qu'on les enregistre ou les écarte)
      S.propositions = S.propositions || []
      ;(d.propositions_nuit || []).forEach(function (p) {
        if (!S.propositions.some(function (x) { return x.uid && x.uid === p.uid })) S.propositions.push(p)
      })
      S.propositions = S.propositions.filter(function (x) { return !x.uid || (d.propositions_nuit || []).some(function (p) { return p.uid === x.uid }) })
      render()
      reprendreTaches(d.taches_ia)
    })
  }
  function retirerProposition(k) {
    var p = S.propositions[k]
    S.propositions.splice(k, 1)
    if (p && p.uid) api('nuitRetirer', { uid: p.uid })
  }
  function act(action, params) {
    return api(action, params).then(load)
  }
  function qtx(q, u) {
    q = parseFloat(q)
    if (u === 'g' && q >= 1000) return num(Math.round(q / 100) / 10) + ' kg'
    if (u === 'ml' && q >= 1000) return num(Math.round(q / 100) / 10) + ' l'
    return num(q) + (u && u !== 'u' ? ' ' + u : '')
  }
  function surplusTile(court) {
    var sp = S.data.surplus || []
    if (!sp.length) return ''
    var h = '<div class="rp-tile warn"><div class="rp-h">📦 Paquets entamés pas encore prévus</div>'
    sp.forEach(function (x) {
      h += '<div class="rp-item"><div class="rp-grow"><b>' + esc(x.nom) + '</b> : ' + qtx(x.reste, x.unite) + ' en trop avant le ' + dateFr(x.dlc)
      if (!court && x.prevu.length) h += '<div class="rp-small">déjà prévu : ' + esc(x.prevu.join(', ')) + '</div>'
      h += '</div>'
      if (x.congelable) h += '<button class="rp-btn sm" data-act="congeler" data-id="' + x.id + '" data-q="' + x.reste + '">❄️ Congeler ' + qtx(x.reste, x.unite) + '</button>'
      h += '</div>'
    })
    h += '<div class="rp-small">Le plugin et l\'IA le placent en priorité dans les prochains menus ; sinon congèle-le avant la date.</div></div>'
    return h
  }
  function dlcBadge(dlc) {
    if (!dlc) return '<span class="rp-badge">sans date</span>'
    var j = Math.round((new Date(dlc + 'T12:00:00') - new Date(S.data.aujourdhui + 'T12:00:00')) / 86400000)
    if (j < 0) return '<span class="rp-badge bad">dépassée</span>'
    if (j === 0) return '<span class="rp-badge bad">aujourd\'hui</span>'
    if (j === 1) return '<span class="rp-badge bad">demain</span>'
    if (j <= 3) return '<span class="rp-badge warn">' + j + ' j</span>'
    return '<span class="rp-badge">' + j + ' j</span>'
  }
  function dateFr(d) {
    var jours = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.']
    var mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
    var x = new Date(d + 'T12:00:00')
    return jours[x.getDay()] + ' ' + x.getDate() + ' ' + mois[x.getMonth()]
  }
  var ORIGINES = { claude: 'IA', base: 'Base', ia: 'Web', manuel: 'Perso', auto: 'Assemblé' }
  var ELEMENTS = ['proteine', 'legume', 'feculent', 'sauce', 'entree']
  function estElement(r) { return ELEMENTS.indexOf(r.type) >= 0 }
  var TYPE_ICONE = { plat: '🍽', proteine: '🍗', legume: '🥦', feculent: '🍚', sauce: '🥫', entree: '🥗', assemblage: '🧩' }
  function badgeType(r) {
    var t = r.type || 'plat'
    if (t === 'plat') return ''
    return '<span class="rp-badge" title="' + esc((S.data.types || {})[t] || '') + '">' + (TYPE_ICONE[t] || '') + ' ' + esc((S.data.types || {})[t] || t) + (r.famille ? ' · ' + esc((S.data.familles || {})[r.famille] || r.famille) : '') + '</span> '
  }
  function tuileRecettes() {
    var g = S.data.gen
    var h = '<div class="rp-tile"><div class="rp-h"><i class="fas fa-book-open"></i> Mes recettes <span class="rp-grow"></span>'
    h += '</div>'
    h += '<div class="rp-small">' + S.data.recettes.length + ' recettes. Pour en ajouter : onglet Recettes → « Proposer avec l\'IA » ou « Nouvelle recette ».</div>'
    h += '<div class="rp-lbl" style="margin-top:8px">Recettes utilisables par catégorie : ' + g.couverture_pct + ' %</div>'
    g.couverture.forEach(function (c) {
      var p = Math.min(100, Math.round(100 * c.n / c.cible))
      h += '<div class="rp-flex" style="font-size:12px;margin-top:3px"><span style="width:150px" class="rp-small">' + esc(c.label) + ' · ' + c.moment + '</span>'
      h += '<div class="rp-grow" style="background:var(--rp-tile2);border-radius:6px;height:8px"><div style="width:' + p + '%;height:8px;border-radius:6px;background:' + (p >= 100 ? 'var(--rp-ok)' : 'var(--rp-warn)') + '"></div></div>'
      h += '<span class="rp-small" style="width:40px;text-align:right">' + c.n + '/' + c.cible + '</span></div>'
    })
    return h + '</div>'
  }
  function stars(r) {
    var h = ''
    for (var i = 1; i <= 5; i++) {
      h += '<i class="fas fa-star rp-star' + (parseInt(r.note || 0, 10) >= i ? ' on' : '') + '" data-act="note" data-id="' + r.id + '" data-note="' + i + '"></i>'
    }
    return h
  }
  function ingTxt(i, f) {
    if (i.q === null || i.q === undefined) return esc(i.n)
    var u = i.u && i.u !== 'u' ? ' ' + i.u : ''
    var e = ''
    if (i.etat === 'cru') e = ' <span class="rp-small">(cru' + (i.q_cuit ? ', ≈ ' + num(Math.round(i.q_cuit * (f || 1) / 5) * 5) + ' g une fois cuit' : '') + ')</span>'
    else if (i.etat === 'cuit') e = ' <span class="rp-small">(cuit)</span>'
    return num(i.q * (f || 1)) + u + ' ' + esc(i.n) + e
  }
  function igTxt(i) {
    return i.ig_de ? ' <span class="rp-small" title="Le soir, féculent à index glycémique bas">(IG bas, au lieu de ' + esc(i.ig_de) + ')</span>' : ''
  }
  function subsBadge(r) {
    return '<span class="rp-badge warn" title="Remplacés automatiquement : aliments que tu n\'aimes pas et produits tout prêts (fait maison)">🔁 ' + esc(r.subs.join(' · ')) + '</span>'
  }
  function jourLibre(jour) {
    var d = new Date(jour + 'T12:00:00')
    return d.getDay() === 0 || d.getDay() === 6 || (S.data.feries || []).indexOf(jour) >= 0
  }
  function compatibles(moment, jour) {
    var riches = S.data.riches
    return S.data.recettes.filter(function (r) {
      if (r.statut !== 'valide' || parseInt(r.avis, 10) < 0 || r.alertes.length) return false
      if (estElement(r)) return false
      var e = r['ecarts_' + (moment === 'soir' ? 'soir' : 'midi')]
      if (e && e.length) return false
      if (r.moment !== 'tous' && r.moment !== moment) return false
      if (moment === 'soir' && riches.indexOf(r.proteine) >= 0) return false
      if (moment === 'midi' && (r.proteine === 'poisson_blanc' || r.proteine === 'fruits_de_mer')) return false
      if (moment === 'midi' && r.proteine === 'poisson_gras' && jour && !jourLibre(jour)) return false
      if (r.froid && !parseInt(S.data.faitChaud, 10)) return false
      return true
    })
  }
  var CACHE_COMP = {}
  function compatiblesCache(moment, jour) {
    var cle = moment + (moment === 'midi' && jour && jourLibre(jour) ? '_libre' : '')
    if (!CACHE_COMP[cle]) {
      CACHE_COMP[cle] = compatibles(moment, jour).slice().sort(function (a, b) {
        return (parseInt(b.avis, 10) || 0) - (parseInt(a.avis, 10) || 0) || String(a.nom_adapte || a.nom).localeCompare(String(b.nom_adapte || b.nom), 'fr')
      })
    }
    return CACHE_COMP[cle]
  }
  /* v12.7 : entrée du plan (petite salade…) */
  function entreesDispo(moment) {
    return S.data.recettes.filter(function (r) { return r.type === 'entree' && r.statut === 'valide' && parseInt(r.avis, 10) >= 0 && (r.moment === 'tous' || r.moment === moment) })
  }
  function selectEntree(slot) {
    if (!parseInt(slot.entree_prevue, 10) || !slot.recette || slot.mange) return ''
    var choix = slot.entree && !parseInt(slot.entree_auto, 10) ? String(slot.entree.id) : (slot.entree ? 'auto' : '0')
    var h = '<select style="margin-top:4px" data-chg="entree" data-jour="' + slot.jour + '" data-moment="' + slot.moment + '" title="Entrée de ce repas">'
    h += '<option value="auto"' + (choix === 'auto' ? ' selected' : '') + '>🥗 Auto' + (slot.entree && choix === 'auto' ? ' : ' + esc(slot.entree.nom) : '') + '</option>'
    entreesDispo(slot.moment).forEach(function (r) { h += '<option value="' + r.id + '"' + (choix === String(r.id) ? ' selected' : '') + '>🥗 ' + esc(r.nom_adapte || r.nom) + '</option>' })
    if (slot.entree && choix !== 'auto' && !entreesDispo(slot.moment).some(function (r) { return r.id == slot.entree.id })) h += '<option value="' + slot.entree.id + '" selected>🥗 ' + esc(slot.entree.nom) + '</option>'
    h += '<option value="0"' + (choix === '0' ? ' selected' : '') + '>Sans entrée</option></select>'
    return h
  }
  function blocEntree(slot, key) {
    if (!parseInt(slot.entree_prevue, 10) || !slot.recette) return ''
    var d = 'data-jour="' + slot.jour + '" data-moment="' + slot.moment + '"'
    var e = slot.entree
    if (!e) {
      if (!entreesDispo(slot.moment).length) return '<div class="rp-row"><span class="rp-badge warn">🥗 Le plan demande une entrée, mais aucune recette n\'est rangée en « Entrée » (onglet Recettes → Repérer les entrées)</span></div>'
      return slot.mange ? '' : '<div class="rp-row"><span class="rp-small">🥗 Sans entrée ce repas</span><button class="rp-btn sm" data-act="entreeAuto" ' + d + '>Remettre une entrée</button></div>'
    }
    var h = '<div class="rp-row" style="align-items:center"><span>🥗 <b>Entrée :</b> ' + esc(e.nom_adapte || e.nom) + '</span>'
    if (!slot.mange) {
      h += '<button class="rp-btn sm" data-act="changerEntree" ' + d + ' title="Entrée suivante"><i class="fas fa-random"></i></button>'
      h += '<button class="rp-btn sm" data-act="sansEntree" ' + d + ' title="Pas d\'entrée pour ce repas"><i class="fas fa-times"></i></button>'
    }
    h += '</div>'
    if (S.open[key]) {
      h += '<div class="rp-recette"><div><div class="rp-lbl">Entrée pour ' + num(slot.couverts) + ' couvert(s)</div><ul class="rp-list">'
      ;(slot.entree_lignes || []).forEach(function (i) { h += '<li>' + ingTxt(i, 1) + '</li>' })
      h += '</ul></div><div><div class="rp-lbl">Préparation</div><div style="white-space:pre-line;font-size:14px;margin-top:6px">' + esc(e.etapes_adaptees || e.etapes || '—') + '</div></div></div>'
    }
    return h
  }
  function selectRecette(slot, cls) {
    var opts = '<option value="0">— choisir —</option>'
    var comp = compatiblesCache(slot.moment, slot.jour)
    var opt = function (r) { return '<option value="' + r.id + '"' + (slot.recette_id == r.id ? ' selected' : '') + '>' + (parseInt(r.avis, 10) === 1 ? '♥ ' : '') + esc(r.nom_adapte || r.nom) + '</option>' }
    var plats = comp.filter(function (r) { return r.type !== 'assemblage' })
    var ass = comp.filter(function (r) { return r.type === 'assemblage' })
    if (ass.length) {
      opts += '<optgroup label="Plats complets">' + plats.map(opt).join('') + '</optgroup><optgroup label="🧩 Assemblés">' + ass.map(opt).join('') + '</optgroup>'
    } else {
      opts += plats.map(opt).join('')
    }
    if (S.data.recettes.some(function (r) { return r.type === 'proteine' })) opts += '<option value="-1">🧩 Composer moi-même…</option>'
    if (slot.recette && !comp.some(function (r) { return r.id == slot.recette_id })) {
      opts += '<option value="' + slot.recette_id + '" selected>⚠ ' + esc(slot.recette.nom) + '</option>'
    }
    return '<select class="' + (cls || '') + '" data-chg="setMenu" data-jour="' + slot.jour + '" data-moment="' + slot.moment + '">' + opts + '</select>'
  }

  /* ---------- rendu ---------- */
  function render() {
    var t = [['jour', 'Aujourd\'hui'], ['semaine', 'Semaine'], ['courses', 'Courses'], ['frigo', 'Frigo'], ['recettes', 'Recettes'], ['gouts', 'Mes goûts']]
    var h = '<div class="rp-top"><span class="rp-title"><i class="fas fa-utensils"></i> Repas</span>'
    t.forEach(function (x) {
      h += '<button class="rp-tab' + (S.tab === x[0] ? ' on' : '') + '" data-act="tab" data-tab="' + x[0] + '">' + x[1] + '</button>'
    })
    h += '<span class="rp-date">' + dateFr(S.data.aujourdhui) + '</span></div>'
    var v = { jour: vJour, semaine: vSemaine, courses: vCourses, frigo: vFrigo, recettes: vRecettes, gouts: vGouts }[S.tab]
    CACHE_COMP = {}
    var corps
    try {
      corps = v()
    } catch (e) {
      // une donnée inattendue ne doit pas empêcher le panneau de s'ouvrir
      if (window.console) console.error('[repas]', e)
      corps = '<div class="rp-tile" style="color:var(--rp-bad)"><b>Erreur d\'affichage de cet onglet</b><div class="rp-small">' + esc(String(e && e.message || e)) + '</div><div class="rp-small">Les autres onglets restent utilisables. Envoie ce message pour correction.</div></div>'
    }
    root.innerHTML = h + corps
  }

  function gamelleOk(r) {
    return !!r && r.moment === 'tous' && !r.riche && parseInt(r.gamelle === undefined ? 1 : r.gamelle, 10) !== 0
  }

  var JOURS = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche']
  function nomJour(d) {
    var x = new Date(d + 'T12:00:00')
    return JOURS[x.getDay() === 0 ? 7 : x.getDay()]
  }

  /** 🥡 sur un soir : nombre de gamelles (0, 1, 2) préparées avec ce plat */
  function boutonGamelle(slot, petit) {
    if (slot.moment !== 'soir' || slot.mange || !gamelleOk(slot.recette)) return ''
    var n = parseInt(slot.pour_demain || 0, 10)
    if (!slot.demain_travail && n === 0) return ''
    var max = parseInt(S.data.gamelleMax || 2, 10)
    var suivant = n >= max ? 0 : n + 1
    var txt = n === 0 ? (petit ? 'Gamelle ?' : 'Faire une gamelle') : (n + ' gamelle' + (n > 1 ? 's' : '') + (petit ? '' : ' (' + (slot.gamelles_pour || []).map(nomJour).join(', ') + ' midi)'))
    return '<button class="rp-btn' + (petit ? ' sm' : '') + (n ? ' on' : '') + '" data-act="gamelle" data-jour="' + slot.jour + '" data-nb="' + suivant + '" title="Cliquer : ' + (suivant ? suivant + ' gamelle(s)' : 'aucune gamelle') + '">🥡 ' + txt + '</button>'
  }

  // apports nutritionnels (table Ciqual de l'Anses), portion adulte
  function nutriCourt(n) {
    if (!n) return ''
    return n.kcal + ' kcal · P ' + Math.round(n.proteines) + ' · G ' + Math.round(n.glucides) + ' · L ' + Math.round(n.lipides) + ' g'
  }
  function nutriBarre(n) {
    var p = n.proteines * 4, g = n.glucides * 4, l = n.lipides * 9, t = p + g + l
    if (!t) return ''
    var seg = function (v, c, lbl) { return '<div title="' + lbl + ' ' + Math.round(100 * v / t) + ' % des calories" style="width:' + (100 * v / t) + '%;background:' + c + '"></div>' }
    return '<div style="display:flex;height:8px;border-radius:6px;overflow:hidden;margin-top:6px">' + seg(p, 'var(--rp-ok)', 'Protéines') + seg(g, 'var(--rp-acc)', 'Glucides') + seg(l, 'var(--rp-warn)', 'Lipides') + '</div>'
      + '<div class="rp-small">Protéines ' + Math.round(100 * p / t) + ' % · glucides ' + Math.round(100 * g / t) + ' % · lipides ' + Math.round(100 * l / t) + ' % des calories</div>'
  }
  function nutriManque(n) {
    return n && n.manquants && n.manquants.length ? '<div class="rp-small" title="Ces ingrédients ne sont pas trouvés dans la table Ciqual : ils ne sont pas comptés.">Non comptés : ' + esc(n.manquants.join(', ')) + '</div>' : ''
  }
  function tuileApports() {
    var j = S.data.jour
    var h = '<div class="rp-tile"><div class="rp-h"><i class="fas fa-fire-alt"></i> Apports du jour</div>'
    if (!j.nutri) return h + '<div class="rp-small">Aucun repas prévu aujourd\'hui.</div></div>'
    var n = j.nutri
    h += '<div style="font-size:22px;font-weight:600">' + n.kcal + ' kcal</div>'
    h += '<div class="rp-small">Protéines ' + Math.round(n.proteines) + ' g · glucides ' + Math.round(n.glucides) + ' g · lipides ' + Math.round(n.lipides) + ' g · fibres ' + Math.round(n.fibres) + ' g</div>'
    h += nutriBarre(n)
    h += '<div class="rp-small" style="margin-top:6px">Midi ' + (j.midi.nutri ? j.midi.nutri.kcal + ' kcal' : '—') + ' · soir ' + (j.soir.nutri ? j.soir.nutri.kcal + ' kcal' : '—') + ' · collations comprises, pour une portion adulte' + (n.repas < 2 ? ' (un seul repas prévu)' : '') + '</div>'
    var moy = S.data.semaine.nutri && S.data.semaine.nutri.moyenne_kcal
    if (moy) h += '<div class="rp-small">Moyenne de la semaine : ' + moy + ' kcal par jour</div>'
    h += nutriManque(n)
    h += '<div class="rp-small" style="margin-top:4px;opacity:.7">Valeurs estimées avec la table Ciqual (Anses)</div>'
    return h + '</div>'
  }
  function carteRepas(slot, titre, icone) {
    var r = slot.recette
    var key = slot.jour + slot.moment
    var h = '<div class="rp-tile' + (slot.mange ? ' ok' : '') + '">'
    h += '<div class="rp-lbl"><i class="fas fa-' + icone + '"></i> ' + titre + ' · ' + num(slot.couverts) + ' couvert' + (slot.couverts > 1 ? 's' : '')
    if (slot.enfant) h += ' <i class="fas fa-child" title="Enfant présent"></i>'
    if (slot.agenda !== null && slot.agenda !== undefined) h += ' · 📅 agenda : ' + num(slot.agenda) + ' pers.'
    if (r && r.temps) h += ' · ' + r.temps + ' min'
    if (r) h += ' · ' + esc(S.data.proteines[r.proteine] || '')
    h += '</div>'
    if (!r && !slot.texte && slot.agenda === 0) {
      return h + '<div class="rp-name rp-small">Personne à la maison (agenda) : pas de repas à prévoir</div></div>'
    }
    if (!r && !slot.texte) {
      h += '<div class="rp-name rp-small">Rien de prévu</div>'
      h += '<div class="rp-row">' + selectRecette(slot, 'rp-grow') + '<button class="rp-btn sm" data-act="changer" data-jour="' + slot.jour + '" data-moment="' + slot.moment + '"><i class="fas fa-random"></i> Au hasard</button></div>'
      return h + '</div>'
    }
    h += '<div class="rp-name">' + (parseInt(slot.reste, 10) === 1 ? '🥡 ' : '') + esc(r ? (r.nom_adapte || r.nom) : slot.texte) + (r && parseInt(r.avis, 10) === 1 ? ' <i class="fas fa-heart" style="color:var(--rp-bad)"></i>' : '') + '</div>'
    if (slot.nutri) h += '<div class="rp-small"><i class="fas fa-fire-alt"></i> ' + nutriCourt(slot.nutri) + ' <span style="opacity:.7">(ta part : 1 couvert' + (slot.couverts != 1 ? ' sur ' + num(slot.couverts) : '') + (slot.entree ? ', entrée' : '') + (slot.moment === 'midi' ? ', fruit compris' : ', laitage compris') + ')</span></div>'
    if (parseInt(slot.reste, 10) === 1) h += '<div class="rp-small">Gamelle préparée ' + (slot.source_jour ? nomJour(slot.source_jour) + ' soir' : 'la veille') + ' : à réchauffer, rien à cuisiner.</div>'
    var ng = parseInt(slot.pour_demain || 0, 10)
    if (ng > 0) h += '<div class="rp-row"><span class="rp-badge warn">🥡 Cuisine ' + ng + ' portion' + (ng > 1 ? 's' : '') + ' de plus et mets-les en boîte pour ' + (slot.gamelles_pour || []).map(function (d) { return nomJour(d) + ' midi' }).join(' et ') + '</span></div>'
    if (r && parseInt(r.plaisir || 0, 10) === 1 && slot.moment === 'soir') h += '<div class="rp-row"><span class="rp-badge ok">🎉 Soir plaisir</span></div>'
    h += blocEntree(slot, key)
    if (r && r.alertes.length) h += '<div class="rp-row">' + r.alertes.map(function (a) { return '<span class="rp-badge bad">' + esc(a) + '</span>' }).join('') + '</div>'
    if (r && r.subs && r.subs.length && parseInt(slot.reste, 10) !== 1) h += '<div class="rp-row">' + subsBadge(r) + '</div>'
    if (r && S.open[key]) {
      h += '<div class="rp-recette"><div><div class="rp-lbl">' + (parseInt(slot.reste, 10) === 1 ? 'Déjà cuisiné hier soir' : 'À cuisiner pour ' + num(slot.couverts) + ' couvert(s)' + (ng > 0 ? ' + ' + ng + ' gamelle' + (ng > 1 ? 's' : '') : '')) + '</div>'
      if (parseInt(slot.reste, 10) !== 1 && (slot.couverts != 1 || ng > 0)) h += '<div class="rp-small" style="margin-bottom:4px">Toute la casserole. Ta part = 1 couvert, les calories ci-dessus sont pour ta part.</div>'
      h += '<ul class="rp-list">'
      var plat = slot.lignes.filter(function (i) { return !i.entree })
      plat.forEach(function (i) { h += '<li>' + ingTxt(i, 1) + (i.ajout ? ' <span class="rp-small">(accompagnement ajouté pour le plan)</span>' : '') + igTxt(i) + '</li>' })
      h += '</ul>' + poeleeTxt(plat) + '<div class="rp-small"><i class="fas fa-balance-scale"></i> Quantités ajustées au plan de la diététicienne (' + (slot.moment === 'soir' ? 'soir' : 'midi') + ')</div>' + nutriManque(slot.nutri) + '</div><div><div class="rp-lbl">Préparation</div><div style="white-space:pre-line;font-size:14px;margin-top:6px">' + esc(r.etapes_adaptees || r.etapes || '—') + '</div>'
      if (r.commentaire) h += '<div class="rp-small" style="margin-top:6px"><i class="fas fa-sticky-note"></i> ' + esc(r.commentaire) + '</div>'
      if (r.source) h += '<div class="rp-small" style="margin-top:6px"><a href="' + esc(r.source) + '" target="_blank" rel="noopener">Recette d\'origine</a></div>'
      h += '</div></div>'
    }
    var d = 'data-jour="' + slot.jour + '" data-moment="' + slot.moment + '"'
    h += '<div class="rp-row">'
    h += slot.mange
      ? '<button class="rp-btn" data-act="annuler" ' + d + '><i class="fas fa-undo"></i> Annuler</button>'
      : '<button class="rp-btn acc" data-act="valider" ' + d + '><i class="fas fa-check"></i> Mangé</button>'
    h += '<button class="rp-btn" data-act="changer" ' + d + '><i class="fas fa-random"></i> Changer</button>'
    h += boutonGamelle(slot, false)
    if (r) {
      h += '<button class="rp-btn" data-act="ouvrir" data-key="' + key + '"><i class="fas fa-book-open"></i> ' + (S.open[key] ? 'Masquer' : 'Recette') + '</button>'
      h += '<button class="rp-btn' + (parseInt(r.avis, 10) === 1 ? ' on' : '') + '" data-act="avis" data-id="' + r.id + '" data-avis="' + (parseInt(r.avis, 10) === 1 ? 0 : 1) + '" title="J\'aime"><i class="fas fa-thumbs-up"></i></button>'
      h += '<button class="rp-btn' + (parseInt(r.avis, 10) === -1 ? ' off' : '') + '" data-act="avis" data-id="' + r.id + '" data-avis="' + (parseInt(r.avis, 10) === -1 ? 0 : -1) + '" title="Je n\'aime pas"><i class="fas fa-thumbs-down"></i></button>'
      h += '<span class="rp-grow"></span>' + stars(r)
    }
    h += '</div>'
    if (!slot.mange) h += '<div class="rp-row">' + selectRecette(slot, 'rp-grow') + '</div>'
    return h + '</div>'
  }

  function collation(titre, texte, icone) {
    return '<div class="rp-tile"><div class="rp-lbl"><i class="fas fa-' + icone + '"></i> ' + titre + '</div><div style="font-size:15px;margin-top:2px">' + esc(texte) + '</div></div>'
  }

  function vJour() {
    var d = S.data
    var p = d.plan
    var g = '<div class="rp-g3"><div>'
    g += collation('Collation du matin · 9 h', p.collation_matin, 'coffee')
    g += carteRepas(d.jour.midi, 'Midi', 'sun')
    g += '<div class="rp-small" style="margin:-4px 0 10px 4px">Plan : ' + (p.midi.entree ? 'entrée ' + esc(p.midi.entree) + ' · ' : '') + 'féculents ' + esc(p.midi.feculent) + ' · légumes ' + esc(p.midi.legumes) + ' · protéines ' + esc(p.midi.vpo) + ' · ' + esc(p.midi.extra) + '</div>'
    g += collation('Collation de l\'après-midi · 16-17 h', p.collation_am, 'apple-alt')
    g += carteRepas(d.jour.soir, 'Soir', 'moon')
    g += '<div class="rp-small" style="margin:-4px 0 10px 4px">Plan : ' + (p.soir.entree ? 'entrée ' + esc(p.soir.entree) + ' · ' : '') + 'féculents ' + esc(p.soir.feculent) + ' · légumes ' + esc(p.soir.legumes) + ' · protéines ' + esc(p.soir.vpo) + ' · ' + esc(p.soir.extra) + '</div>'
    g += '</div><div>'

    var urgent = d.stock.filter(function (s) {
      if (!s.dlc) return false
      return (new Date(s.dlc + 'T12:00:00') - new Date(d.aujourdhui + 'T12:00:00')) / 86400000 <= 2
    })
    if (urgent.length) {
      g += '<div class="rp-tile warn"><div class="rp-h" style="color:var(--rp-warn)"><i class="fas fa-exclamation-triangle"></i> À finir vite</div>'
      urgent.forEach(function (s) { g += '<div class="rp-item"><span class="rp-grow">' + esc(s.nom) + ' <span class="rp-small">' + num(s.quantite) + ' ' + esc(s.unite) + '</span></span>' + dlcBadge(s.dlc) + '</div>' })
      g += '</div>'
    }
    g += '<div class="rp-tile"><div class="rp-h"><i class="fas fa-snowflake"></i> Frigo <span class="rp-grow"></span><button class="rp-btn sm" data-act="tab" data-tab="frigo">Gérer</button></div>'
    var frigo = d.stock.filter(function (s) { return s.lieu === 'frigo' }).slice(0, 10)
    if (!frigo.length) g += '<div class="rp-small">Frigo vide.</div>'
    frigo.forEach(function (s) { g += '<div class="rp-item"><span class="rp-grow">' + esc(s.nom) + ' <span class="rp-small">' + num(s.quantite) + ' ' + esc(s.unite) + '</span></span>' + dlcBadge(s.dlc) + '</div>' })
    g += '</div></div><div>'

    g += tuileApports()
    g += '<div class="rp-tile"><div class="rp-h"><i class="fas fa-forward"></i> Demain</div>'
    ;['midi', 'soir'].forEach(function (m) {
      var s = d.demain[m]
      g += '<div class="rp-item"><span class="rp-lbl" style="width:40px">' + m + '</span><span class="rp-grow">' + esc(s.recette ? s.recette.nom : (s.texte || 'Non planifié')) + '</span>' + (s.enfant ? '<i class="fas fa-child"></i>' : '') + '</div>'
    })
    g += '</div>'
    var sem = d.semaine
    g += '<div class="rp-tile' + (sem.alertes.length ? ' warn' : '') + '"><div class="rp-h"><i class="fas fa-clipboard-check"></i> Semaine en cours</div>'
    g += '<div class="rp-small">Œufs : ' + sem.oeufs + ' / ' + d.plan.regles.max_oeufs + ' · Protéines riches midi : ' + sem.riches + ' / ' + d.plan.regles.max_riches_midi + '</div>'
    if (sem.vides) g += '<div class="rp-small">' + sem.vides + ' repas non planifié(s)</div>'
    sem.alertes.forEach(function (a) { g += '<div class="rp-small" style="color:var(--rp-warn)">⚠ ' + esc(a) + '</div>' })
    g += '<div class="rp-row"><button class="rp-btn sm" data-act="tab" data-tab="semaine">Voir la semaine</button></div></div>'
    var co = d.courses
    g += '<div class="rp-tile"><div class="rp-h"><i class="fas fa-shopping-cart"></i> Courses <span class="rp-grow"></span><button class="rp-btn sm" data-act="tab" data-tab="courses">Ouvrir</button></div>'
    g += co.items.length
      ? '<div class="rp-small">' + co.restants + ' article(s) à acheter</div></div>'
      : '<div class="rp-small">Pas encore de liste pour cette semaine.</div></div>'
    g += tuileRecettes()
    g += '</div></div>'
    return g
  }

  var PROCHES = { 'francais|mediterraneen': 2, 'mediterraneen|oriental': 2, 'indien|oriental': 1, 'asiatique|indien': 1, 'mediterraneen|mexicain': 1 }
  function affinite(a, b) {
    a = a || 'neutre'; b = b || 'neutre'
    if (a === b) return 3
    if (a === 'neutre' || b === 'neutre') return 2
    return PROCHES[a < b ? a + '|' + b : b + '|' + a] || 0
  }
  /** Choisir soi-même : une protéine, des légumes et un féculent qui vont ensemble */
  function tuileComposer() {
    var c = S.composer, m = c.moment
    var ok = function (r) {
      if (r.statut !== 'valide' || parseInt(r.avis, 10) < 0) return false
      if (r.moment !== 'tous' && r.moment !== m) return false
      if (m === 'soir' && S.data.riches.indexOf(r.proteine) >= 0) return false
      if (m === 'midi' && (r.proteine === 'poisson_blanc' || r.proteine === 'fruits_de_mer')) return false
      return true
    }
    var de = function (t) { return S.data.recettes.filter(function (r) { return r.type === t && ok(r) }) }
    var P = de('proteine'), L = de('legume'), F = de('feculent'), SA = de('sauce')
    var p = P.filter(function (r) { return r.id == c.p })[0]
    var l = L.filter(function (r) { return r.id == c.l })[0]
    var tri = function (liste, fams) {
      return liste.map(function (r) {
        var a = Math.min.apply(null, fams.map(function (f) { return affinite(f, r.famille) }))
        return { r: r, a: a - (m === 'soir' && parseInt(r.ig_soir || 0, 10) > 0 ? 2 : 0) }
      }).sort(function (x, y) { return y.a - x.a || String(x.r.nom).localeCompare(String(y.r.nom), 'fr') })
    }
    var sel = function (k, items, valeur, vide) {
      var o = '<option value="">' + vide + '</option>'
      items.forEach(function (x) {
        var r = x.r || x
        o += '<option value="' + r.id + '"' + (valeur == r.id ? ' selected' : '') + '>' + (x.a !== undefined && x.a <= 0 ? '· ' : (x.a === 3 ? '★ ' : '')) + esc(r.nom) + '</option>'
      })
      return '<select data-chg="compose" data-k="' + k + '" style="min-width:200px">' + o + '</select>'
    }
    var h = '<div class="rp-tile" style="border:2px solid var(--rp-acc)"><div class="rp-h">🧩 Composer le repas · ' + esc(nomJour(c.jour)) + ' ' + m + '</div>'
    h += '<div class="rp-row">'
    h += sel('p', P, c.p, '🍗 Protéine…')
    h += sel('l', p ? tri(L, [p.famille]) : L, c.l, '🥦 Légumes…')
    h += sel('f', p && l ? tri(F, [p.famille, l.famille]) : F, c.f, '🍚 Féculent…')
    if (SA.length) h += sel('s', p && l ? tri(SA, [p.famille, l.famille]) : SA, c.s, '🥫 Sans sauce (ou choisis-en une)…')
    h += '</div><div class="rp-small">★ = même famille de goût · les plus adaptés sont en haut' + (m === 'soir' ? ' (féculents à IG bas d\'abord pour le soir)' : '') + '. Les quantités sont celles du plan.</div>'
    h += '<div class="rp-row"><button class="rp-btn acc" data-act="servirComposition"' + (c.p && c.l && c.f ? '' : ' disabled') + '><i class="fas fa-check"></i> Mettre au menu</button><button class="rp-btn" data-act="annulerComposition">Annuler</button></div>'
    return h + '</div>'
  }

  function vSemaine() {
    var sem = S.data.semaine
    var h = S.composer ? tuileComposer() : ''
    h += '<div class="rp-flex" style="margin-bottom:10px">'
    h += '<button class="rp-btn" data-act="semaine" data-dir="-1"><i class="fas fa-chevron-left"></i></button>'
    h += '<span style="font-weight:600">Du ' + dateFr(sem.debut) + ' soir au ' + dateFr(sem.fin) + ' midi</span>'
    // une semaine à la fois : pas de semaine future, les semaines passées en lecture seule
    if (S.offset < 0) h += '<button class="rp-btn" data-act="semaine" data-dir="1"><i class="fas fa-chevron-right"></i></button><button class="rp-btn sm" data-act="semaine" data-dir="0">Cette semaine</button>'
    h += '<span class="rp-grow"></span><span class="rp-small">Œufs ' + sem.oeufs + '/' + S.data.plan.regles.max_oeufs + ' · Riches midi ' + sem.riches + '/' + S.data.plan.regles.max_riches_midi + ' · ' + sem.vides + ' à planifier' + (sem.nutri && sem.nutri.moyenne_kcal ? ' · moyenne ' + sem.nutri.moyenne_kcal + ' kcal/jour' : '') + '</span></div>'
    h += '<div class="rp-tile"><div class="rp-flex"><span class="rp-grow"></span>'
    if (S.offset === 0) {
      h += '<button class="rp-btn acc" data-act="genererSemaine" data-ecraser="0"><i class="fas fa-magic"></i> Compléter la semaine</button>'
      h += '<button class="rp-btn" data-act="genererSemaine" data-ecraser="1"><i class="fas fa-redo"></i> Tout regénérer</button>'
      if ((S.data.claude || {}).ok) h += '<button class="rp-btn" data-act="menuIA" title="L\'IA choisit les repas pas encore décidés dans ton carnet, en suivant le plan"><i class="fas fa-moon"></i> Composer avec ' + esc(IA()) + '</button>'
      h += '<button class="rp-btn" data-act="viderSemaine"><i class="fas fa-eraser"></i> Vider la semaine</button>'
    } else {
      h += '<span class="rp-small">Semaine passée</span>'
    }
    h += '</div>'
    if (S.data.gen.rapport) h += '<div class="rp-small" style="margin-top:6px"><i class="fas fa-clipboard-list"></i> ' + esc(S.data.gen.rapport) + '</div>'
    var mi = S.data.menu_ia || {}
    if (mi.debut === sem.debut && ((mi.choix || []).length || mi.resume)) {
      h += '<details style="margin-top:6px"><summary class="rp-small" style="cursor:pointer"><i class="fas fa-moon"></i> Pourquoi ces repas (' + esc(mi.date || '') + ')</summary>'
      h += mi.choix.map(function (c) { return '<div class="rp-small"><b>' + esc(c.label) + '</b> : ' + esc(c.nom) + (c.pourquoi ? ' — <i>' + esc(c.pourquoi) + '</i>' : '') + '</div>' }).join('')
      h += '</details>'
    }
    if (mi.debut === sem.debut && (mi.journal || []).length) {
      h += '<details style="margin-top:4px"><summary class="rp-small" style="cursor:pointer"><i class="fas fa-robot"></i> Ce qu\'a fait l\'agent (' + mi.journal.length + ' tours)</summary>'
      h += mi.journal.map(function (j) { return '<div class="rp-small" style="margin:3px 0"><b>' + j.tour + '. ' + esc(j.outil) + '</b>' + (j.pensee ? ' — ' + esc(j.pensee) : '') + '<div style="opacity:.75;white-space:pre-line">' + esc(j.resultat) + '</div></div>' }).join('')
      h += '</details>'
    }
    h += '</div>'
    if (sem.alertes.length) {
      h += '<div class="rp-tile warn">' + sem.alertes.map(function (a) { return '<div style="color:var(--rp-warn)">⚠ ' + esc(a) + '</div>' }).join('') + '</div>'
    }
    var jours = {}
    var ordre = []
    sem.slots.forEach(function (s) {
      if (!jours[s.jour]) { jours[s.jour] = { label: s.label, midi: null, soir: null }; ordre.push(s.jour) }
      jours[s.jour][s.moment] = s
    })
    h += '<div class="rp-week">'
    ordre.forEach(function (j) {
      var J = jours[j]
      var nj = sem.nutri && sem.nutri.jours[j]
      h += '<div><div class="rp-day' + (j === S.data.aujourdhui ? ' today' : '') + '">' + J.label + (nj ? '<div class="rp-small" style="font-weight:normal" title="' + esc(nutriCourt(nj)) + ', collations comprises">' + nj.kcal + ' kcal' + (nj.complet ? '' : ' (partiel)') + '</div>' : '') + '</div>'
      ;['midi', 'soir'].forEach(function (m) {
        var s = J[m]
        if (!s) { h += '<div class="rp-slot" style="visibility:hidden"></div>'; return }
        h += '<div class="rp-slot' + (s.mange ? ' mange' : '') + (s.passe && !s.mange ? ' passe' : '') + '">'
        h += '<div class="rp-lbl"><i class="fas fa-' + (m === 'midi' ? 'sun' : 'moon') + '"></i> ' + m
        if (s.enfant) h += ' <i class="fas fa-child" title="Enfant présent"></i>'
        if (s.agenda !== null && s.agenda !== undefined) h += ' <span title="Agenda : ' + num(s.agenda) + ' personne(s) à la maison">📅 ' + num(s.agenda) + '</span>'
        if (s.recette && parseInt(s.recette.avis, 10) === 1) h += ' <i class="fas fa-heart" style="color:var(--rp-bad)"></i>'
        h += '</div>'
        if (parseInt(s.reste, 10) === 1) h += '<div class="rp-small">🥡 gamelle du ' + (s.source_jour ? nomJour(s.source_jour) : 'soir') + '</div>'
        if (m === 'soir' && s.recette && parseInt(s.recette.plaisir || 0, 10) === 1) h += '<div class="rp-small">🎉 plaisir</div>'
        if (s.nutri) h += '<div class="rp-small" title="' + esc(nutriCourt(s.nutri)) + '">' + s.nutri.kcal + ' kcal</div>'
        h += s.mange ? '<div style="font-size:13px;margin:4px 0">' + esc(s.recette ? s.recette.nom : s.texte) + '</div>' : selectRecette(s)
        if (s.mange && s.entree) h += '<div class="rp-small">🥗 ' + esc(s.entree.nom) + '</div>'
        h += selectEntree(s)
        var bg = boutonGamelle(s, true)
        if (bg) h += '<div style="margin-top:4px">' + bg + '</div>'
        var opts = [['auto', 'Auto (' + num(s.auto !== undefined && s.auto !== null ? s.auto : 1 + (s.enfant ? S.data.enfantCoef : 0)) + ')'], ['0', '0 (dehors)'], ['1', '1'], [String(1 + S.data.enfantCoef), num(1 + S.data.enfantCoef) + ' (avec enfant)'], ['2', '2'], ['3', '3'], ['4', '4']]
        h += '<select style="margin-top:4px" data-chg="couverts" data-jour="' + s.jour + '" data-moment="' + m + '">'
        opts.forEach(function (o) {
          var sel = (s.force === null && o[0] === 'auto') || (s.force !== null && parseFloat(o[0]) === s.force)
          h += '<option value="' + o[0] + '"' + (sel ? ' selected' : '') + '>' + o[1] + ' couv.</option>'
        })
        h += '</select></div>'
      })
      h += '</div>'
    })
    h += '</div>'
    h += '<div class="rp-small" style="margin-top:6px">♥ = recette aimée · <i class="fas fa-child"></i> = enfant présent · 🥡 = le plat du soir est cuisiné en plus pour 1 ou 2 gamelles des midis suivants (clique pour changer le nombre) · 🎉 = soir plaisir · « Compléter » garde ce que tu as déjà choisi, « Tout regénérer » remplace tout sauf les repas mangés ou passés.</div>'
    return h
  }

  function vCourses() {
    var d = S.data
    var co = d.courses
    var sem = d.semaine
    var h = '<div class="rp-tile"><div class="rp-flex" style="flex-wrap:wrap">'
    h += '<span class="rp-grow"><b>Courses du ' + dateFr(sem.debut) + '</b> · ' + co.restants + ' à acheter</span>'
    h += '<button class="rp-btn acc" data-act="genererCourses"><i class="fas fa-sync"></i> ' + (co.items.length ? 'Recalculer' : 'Générer la liste') + '</button>'
    if ((d.claude || {}).ok && co.restants > 1) h += '<button class="rp-btn" data-act="coursesIA" title="L\'IA relit la liste et regroupe les lignes qui sont le même produit"><i class="fas fa-object-group"></i> Regrouper les doublons</button>'
    h += '</div>'
    h += '<div class="rp-small" style="margin-top:4px">Calculée depuis les repas de la semaine, les achats fixes (collations, fruits, laitages) et moins ce qui est déjà au frigo. Les articles cochés ou ajoutés à la main sont gardés. Herbes fraîches en bouquets, épices en pot (rien si le pot est au placard).</div>'
    if (d.courses_ia && d.courses_ia.txt) h += '<div class="rp-small" style="margin-top:4px"><i class="fas fa-robot"></i> Relue par l\'IA le ' + esc(d.courses_ia.date) + ' : ' + esc(d.courses_ia.txt) + '</div>'
    var al = d.courses_alias || {}
    var nal = Object.keys(al).length
    if (nal) {
      h += '<details style="margin-top:4px"><summary class="rp-small">' + nal + ' regroupement(s) appris</summary>'
      Object.keys(al).forEach(function (k) {
        h += '<div class="rp-item"><div class="rp-grow rp-small">' + esc(k) + ' → <b>' + esc(al[k]) + '</b></div><button class="rp-btn sm" data-act="aliasDel" data-cle="' + esc(k) + '" title="Ne plus regrouper" aria-label="oublier"><i class="fas fa-unlink"></i></button></div>'
      })
      h += '</details>'
    }
    h += '</div>'

    h += surplusTile(true)
    var par = {}
    co.items.forEach(function (it) { (par[it.rayon] = par[it.rayon] || []).push(it) })
    h += '<div class="rp-g2">'
    Object.keys(par).forEach(function (rayon) {
      var items = par[rayon]
      var reste = items.filter(function (i) { return !parseInt(i.coche, 10) }).length
      h += '<div class="rp-tile"><div class="rp-h"><i class="fas fa-shopping-basket"></i> ' + esc(rayon) + ' <span class="rp-badge">' + reste + '</span></div>'
      items.forEach(function (it) {
        var c = parseInt(it.coche, 10) === 1
        var qte = it.quantite !== null ? num(it.quantite) + ' ' + esc(it.unite && it.unite !== 'u' ? it.unite : '') : ''
        h += '<div class="rp-item"' + (c ? ' style="opacity:.55"' : '') + '><div class="rp-grow"><div style="' + (c ? 'text-decoration:line-through' : '') + '">' + esc(it.nom) + '</div>'
        var pk = ''
        if (it.cond_q !== null && it.cond_q !== undefined && parseFloat(it.cond_q) > 0) {
          var plus = parseFloat(it.achat_q) - parseFloat(it.quantite)
          pk = ' · 📦 ' + (parseInt(it.paquets, 10) > 1 ? it.paquets + ' × ' : '') + qtx(it.cond_q, it.unite) + (plus > 0.5 ? ' (' + qtx(plus, it.unite) + ' en plus au frigo)' : '')
        }
        h += '<div class="rp-small">' + qte + pk + (parseInt(it.manuel, 10) ? ' · ajouté' : '') + '</div>' + (it.pour ? '<div class="rp-small" style="opacity:.7">pour : ' + esc(it.pour) + '</div>' : '') + '</div>'
        if (!c && String(S.achatId) === String(it.id)) {
          var uu = it.unite === 'g' ? ['g', 'kg'] : it.unite === 'ml' ? ['ml', 'l'] : [it.unite || 'u']
          var def = it.achat_q !== null && it.achat_q !== undefined ? parseFloat(it.achat_q) : parseFloat(it.quantite)
          h += '</div><div class="rp-row" id="rp-achat" style="margin:0 0 6px 0"><span class="rp-small">Acheté en vrai :</span>'
          h += '<input data-f="achat" type="number" step="any" min="0" value="' + (isNaN(def) ? '' : def) + '" style="width:90px">'
          h += '<select data-f="achat_u">' + uu.map(function (u) { return '<option>' + esc(u) + '</option>' }).join('') + '</select>'
          h += '<button class="rp-btn sm acc" data-act="cocherAchat" data-id="' + it.id + '"><i class="fas fa-check"></i> Au frigo</button>'
          h += '<button class="rp-btn sm" data-act="achatAnnuler">Annuler</button></div>'
          h += '<div class="rp-small" style="margin-bottom:6px">Le reste du paquet part au frigo, et le plugin retient la taille du paquet pour la prochaine fois.</div>'
          return
        }
        if (c) {
          h += '<button class="rp-btn sm" data-act="decocher" data-id="' + it.id + '" aria-label="annuler"><i class="fas fa-undo"></i></button>'
        } else {
          h += '<button class="rp-btn sm acc" data-act="cocher" data-id="' + it.id + '" aria-label="acheté"><i class="fas fa-check"></i></button>'
          h += '<button class="rp-btn sm" data-act="achat" data-id="' + it.id + '" title="Acheté une autre quantité (barquette de 1 kg…)" aria-label="autre quantité">📦</button>'
          h += '<button class="rp-btn sm" data-act="delCourse" data-id="' + it.id + '" aria-label="retirer"><i class="fas fa-times"></i></button>'
        }
        h += '</div>'
      })
      h += '</div>'
    })
    h += '</div>'
    if (!co.items.length) h += '<div class="rp-tile rp-small">Choisis ou génère les repas de la semaine, puis « Générer la liste ».</div>'

    h += '<div class="rp-tile"><div class="rp-h"><i class="fas fa-plus"></i> Ajouter un article</div><div class="rp-row" id="rp-addcourse">'
    h += '<input class="rp-grow" data-f="nom" placeholder="Papier toilette" style="min-width:160px">'
    h += '<input data-f="quantite" type="number" step="any" min="0" placeholder="Qté" style="width:80px">'
    h += '<select data-f="unite">' + UNITES.map(function (u) { return '<option>' + u + '</option>' }).join('') + '</select>'
    h += '<button class="rp-btn acc" data-act="ajouterCourse"><i class="fas fa-plus"></i> Ajouter</button></div><div class="rp-small" id="rp-courseerr" style="color:var(--rp-bad)"></div></div>'
    h += '<div class="rp-small">Basiques du placard à vérifier (jamais ajoutés automatiquement) : ' + esc(String(d.plan.basiques || '').split('\n').filter(Boolean).join(', ')) + '</div>'
    return h
  }

  function vFrigo() {
    var e = S.editStock || { id: '', nom: '', quantite: '', unite: 'u', dlc: '', lieu: 'frigo' }
    var h = '<div class="rp-tile"><div class="rp-h"><i class="fas fa-' + (e.id ? 'edit' : 'plus') + '"></i> ' + (e.id ? 'Modifier un produit' : 'Ajouter un produit') + '</div>'
    h += '<div class="rp-row" id="rp-stockform">'
    h += '<input class="rp-grow" data-f="nom" placeholder="Courgettes" value="' + esc(e.nom) + '" style="min-width:160px">'
    h += '<input data-f="quantite" type="number" step="any" min="0" placeholder="Qté" value="' + esc(e.quantite) + '" style="width:90px">'
    h += '<select data-f="unite">' + UNITES.map(function (u) { return '<option' + (e.unite === u ? ' selected' : '') + '>' + u + '</option>' }).join('') + '</select>'
    h += '<input data-f="dlc" type="date" value="' + esc(e.dlc || '') + '">'
    h += '<select data-f="lieu">' + Object.keys(LIEUX).map(function (k) { return '<option value="' + k + '"' + (e.lieu === k ? ' selected' : '') + '>' + LIEUX[k] + '</option>' }).join('') + '</select>'
    h += '<button class="rp-btn acc" data-act="saveStock"><i class="fas fa-check"></i> ' + (e.id ? 'Enregistrer' : 'Ajouter') + '</button>'
    if (e.id) h += '<button class="rp-btn" data-act="cancelStock">Annuler</button>'
    h += '</div><div class="rp-small" id="rp-stockerr" style="color:var(--rp-bad)"></div></div>'
    h += surplusTile(false)

    h += '<div class="rp-g3">'
    Object.keys(LIEUX).forEach(function (lieu) {
      var items = S.data.stock.filter(function (s) { return s.lieu === lieu })
      h += '<div class="rp-tile"><div class="rp-h">' + LIEUX[lieu] + ' <span class="rp-badge">' + items.length + '</span></div>'
      if (!items.length) h += '<div class="rp-small">Vide.</div>'
      items.forEach(function (s) {
        var pas = { g: 50, ml: 50, kg: 0.1, l: 0.1, cl: 10 }[s.unite] || 1
        h += '<div class="rp-item"><div class="rp-grow"><div>' + esc(s.nom) + '</div><div class="rp-small">' + num(s.quantite) + ' ' + esc(s.unite) + '</div></div>'
        h += dlcBadge(s.dlc)
        h += '<button class="rp-btn sm" data-act="qty" data-id="' + s.id + '" data-d="-' + pas + '" aria-label="moins"><i class="fas fa-minus"></i></button>'
        h += '<button class="rp-btn sm" data-act="qty" data-id="' + s.id + '" data-d="' + pas + '" aria-label="plus"><i class="fas fa-plus"></i></button>'
        h += '<button class="rp-btn sm" data-act="editStock" data-id="' + s.id + '" aria-label="modifier"><i class="fas fa-pen"></i></button>'
        h += '<button class="rp-btn sm" data-act="delStock" data-id="' + s.id + '" aria-label="supprimer"><i class="fas fa-trash"></i></button></div>'
      })
      h += '</div>'
    })
    h += '</div>'
    var conds = S.data.conditionnements || {}
    h += '<div class="rp-tile"><div class="rp-h">📦 Conditionnements <span class="rp-badge">' + Object.keys(conds).length + '</span></div>'
    h += '<div class="rp-small" style="margin-bottom:6px">Taille des paquets que tu achètes. La liste de courses arrondit au paquet, et le reste part au frigo. Appris tout seul quand tu coches avec 📦 une autre quantité.</div>'
    Object.keys(conds).forEach(function (k) {
      h += '<div class="rp-item"><div class="rp-grow">' + esc(conds[k].nom) + '</div><span class="rp-small">' + qtx(conds[k].q, conds[k].u) + '</span>'
      h += '<button class="rp-btn sm" data-act="condDel" data-cle="' + esc(k) + '" aria-label="supprimer"><i class="fas fa-trash"></i></button></div>'
    })
    h += '<div class="rp-row" id="rp-cond" style="margin-top:6px"><input class="rp-grow" data-f="nom" placeholder="Filet de poulet" style="min-width:140px">'
    h += '<input data-f="q" type="number" step="any" min="0" placeholder="1" style="width:80px">'
    h += '<select data-f="u"><option>kg</option><option>g</option><option>u</option><option>l</option><option>ml</option></select>'
    h += '<button class="rp-btn acc" data-act="condAdd"><i class="fas fa-plus"></i> Ajouter</button></div><div class="rp-small" id="rp-conderr" style="color:var(--rp-bad)"></div></div>'
    return h
  }

  function poeleeTxt(lignes) {
    var p = (lignes || []).filter(function (i) { return i.poelee })[0]
    return p ? '<div class="rp-small" style="margin-top:4px"><i class="fas fa-fire"></i> <b>Poêlée maison :</b> ' + esc(p.poelee) + '</div>' : ''
  }
  function ingLignes(ings) {
    return (ings || []).map(function (i) {
      if (i.q === null || i.q === undefined) return i.n
      return String(i.q).replace('.', ',') + (i.u && i.u !== 'u' ? ' ' + i.u : '') + ' ' + i.n
    }).join('\n')
  }
  function IA() { return (S.data.claude || {}).nom || 'Agent Ollama' }
  function noteIA(p) {
    var h = ''
    if (p.changements) h += '<div class="rp-small"><i class="fas fa-robot"></i> ' + esc(p.changements) + '</div>'
    if (p.adaptations && p.adaptations.length) h += '<div class="rp-small"><i class="fas fa-balance-scale"></i> Ramenée au plan : ' + esc(p.adaptations.join(' ; ')) + '</div>'
    if (p.ecarts && p.ecarts.length) h += '<div class="rp-small" style="color:var(--rp-bad)">Hors plan : ' + esc(p.ecarts.join(' ; ')) + '</div>'
    return h
  }
  function formRecette() {
    var e = S.editRecette
    var ing = ingLignes(e.ingredients)
    var h = '<div class="rp-tile" id="rp-recform"><div class="rp-h"><i class="fas fa-' + (e.id ? 'edit' : 'plus') + '"></i> ' + (e.id ? 'Modifier la recette' : 'Nouvelle recette') + '</div>'
    h += '<div class="rp-g2"><div>'
    h += '<div class="rp-lbl">Nom</div><input class="rp-full" data-f="nom" value="' + esc(e.nom || '') + '" placeholder="Poulet citron, riz et courgettes">'
    var te = e.type || 'plat'
    h += '<div class="rp-row">'
    h += '<div><div class="rp-lbl">Sorte</div><select data-f="type">' + ['plat', 'entree', 'proteine', 'legume', 'feculent', 'sauce'].map(function (k) { return '<option value="' + k + '"' + (te === k ? ' selected' : '') + '>' + TYPE_ICONE[k] + ' ' + esc((S.data.types || {})[k] || k) + '</option>' }).join('') + '</select></div>'
    h += '<div><div class="rp-lbl">Famille de goût</div><select data-f="famille"><option value="">—</option>' + Object.keys(S.data.familles || {}).map(function (k) { return '<option value="' + k + '"' + (e.famille === k ? ' selected' : '') + '>' + esc(S.data.familles[k]) + '</option>' }).join('') + '</select></div>'
    h += '</div><div class="rp-small">Protéine, légumes ou féculent seuls sont des éléments : le plugin les assemble en repas (même famille de goût), avec les quantités du plan (150 g de protéine, 150 g de légumes, 85 g de féculent cru par portion).</div>'
    h += '<div class="rp-row">'
    h += '<div><div class="rp-lbl">Protéine</div><select data-f="proteine">' + Object.keys(S.data.proteines).map(function (k) { return '<option value="' + k + '"' + (e.proteine === k ? ' selected' : '') + '>' + esc(S.data.proteines[k]) + '</option>' }).join('') + '</select></div>'
    h += '<div><div class="rp-lbl">Moment</div><select data-f="moment">' + Object.keys(MOMENTS).map(function (k) { return '<option value="' + k + '"' + ((e.moment || 'tous') === k ? ' selected' : '') + '>' + MOMENTS[k] + '</option>' }).join('') + '</select></div>'
    h += '<div><div class="rp-lbl">Temps (min)</div><input data-f="temps" type="number" min="0" style="width:90px" value="' + esc(e.temps || '') + '"></div>'
    h += '</div>'
    h += '<div class="rp-lbl" style="margin-top:8px">Ingrédients pour 1 portion adulte (une ligne par ingrédient)</div>'
    h += '<textarea data-f="ingredients_txt" rows="7" placeholder="150 g blanc de poulet&#10;210 g riz cuit&#10;150 g courgettes&#10;1 cs huile d\'olive">' + esc(ing) + '</textarea>'
    h += '</div><div>'
    h += '<div class="rp-lbl">Préparation</div><textarea data-f="etapes" rows="7">' + esc(e.etapes || '') + '</textarea>'
    h += '<div class="rp-lbl" style="margin-top:8px">Lien de la recette d\'origine</div><input class="rp-full" data-f="source" value="' + esc(e.source || '') + '" placeholder="https://www.marmiton.org/…">'
    h += '<label class="rp-small" style="display:block;margin-top:8px"><input type="checkbox" data-f="gamelle"' + (e.gamelle === undefined || parseInt(e.gamelle, 10) !== 0 ? ' checked' : '') + '> Se prépare la veille et se réchauffe en gamelle</label>'
    h += '<label class="rp-small" style="display:block"><input type="checkbox" data-f="plaisir"' + (parseInt(e.plaisir || 0, 10) === 1 ? ' checked' : '') + '> Plat plaisir (proposé les soirs plaisir)</label>'
    h += '<div class="rp-lbl" style="margin-top:8px">Note perso</div><input class="rp-full" data-f="commentaire" value="' + esc(e.commentaire || '') + '" placeholder="Moins de sel, doubler les légumes…">'
    h += '</div></div>'
    h += '<div class="rp-small" style="margin-top:6px">Viande rouge, poisson gras et saucisses passent automatiquement en « midi uniquement ».</div>'
    var cl = S.data.claude || {}
    h += '<div class="rp-tile" style="margin-top:8px;background:var(--rp-tile2)">'
    if (cl.ok) {
      h += '<div class="rp-lbl"><i class="fas fa-robot"></i> Change les quantités ou ajoute des ingrédients ci-dessus, dis à ' + esc(IA()) + ' ce que tu veux, et l\'IA adapte la recette (étapes comprises) en restant dans le plan</div>'
      h += '<div class="rp-row"><input class="rp-grow" id="rp-demande" value="' + esc(S.demande || '') + '" placeholder="J\'ai ajouté des champignons et du parmesan, je la veux plus crémeuse…">'
      h += '<button class="rp-btn acc" data-act="adapterIA"' + (S.iaEnCours ? ' disabled' : '') + '>' + (S.iaEnCours ? '<i class="fas fa-spinner fa-spin"></i> ' + esc(IA()) + ' adapte…' : '<i class="fas fa-magic"></i> Adapter avec ' + esc(IA())) + '</button></div>'
    } else {
      h += '<div class="rp-small"><i class="fas fa-robot"></i> ' + esc(IA()) + ' n\'est pas prêt : ' + esc(cl.raison || 'voir la configuration du plugin') + '</div>'
    }
    if (S.noteIA) h += noteIA(S.noteIA)
    h += '</div>'
    h += '<div class="rp-row"><button class="rp-btn acc" data-act="saveRecette"><i class="fas fa-check"></i> Enregistrer</button><button class="rp-btn" data-act="cancelRecette">Annuler</button><span class="rp-small" id="rp-recerr" style="color:var(--rp-bad)"></span></div>'
    return h + '</div>'
  }

  function tuileProposer() {
    var cl = S.data.claude || {}
    var h = '<div class="rp-tile"><div class="rp-h"><i class="fas fa-robot"></i> Proposer avec ' + esc(IA()) + '</div>'
    if (!cl.ok) return h + '<div class="rp-small">' + esc(IA()) + ' n\'est pas prêt : ' + esc(cl.raison || 'voir la configuration du plugin') + '</div></div>'
    h += '<div class="rp-row" id="rp-proposer"><input class="rp-grow" data-f="envie" value="' + esc(S.envie || '') + '" placeholder="Plats crémeux au poulet, poisson pour le soir… ou colle le lien d\'une recette (Marmiton…)" style="min-width:200px">'
    h += '<select data-f="nb">' + [1, 2, 3, 4, 5].map(function (n) { return '<option' + (n === 3 ? ' selected' : '') + '>' + n + '</option>' }).join('') + '</select>'
    h += '<select data-f="moment"><option value="tous">Midi ou soir</option><option value="midi">Midi</option><option value="soir">Soir</option></select>'
    h += '<select data-f="type">' + [['plat', '🍽 Plats complets'], ['proteine', '🍗 Protéines'], ['legume', '🥦 Légumes'], ['feculent', '🍚 Féculents'], ['sauce', '🥫 Sauces']].map(function (o) { return '<option value="' + o[0] + '"' + ((S.typeProp || 'plat') === o[0] ? ' selected' : '') + '>' + o[1] + '</option>' }).join('') + '</select>'
    h += '<button class="rp-btn acc" data-act="proposerIA"' + (S.iaEnCours ? ' disabled' : '') + '>' + (S.iaEnCours ? '<i class="fas fa-spinner fa-spin"></i> ' + esc(IA()) + ' cherche…' : '<i class="fas fa-lightbulb"></i> Proposer') + '</button></div>'
    h += '<div class="rp-small">' + esc(IA()) + ' écrit des recettes gourmandes adaptées au plan. Tu peux les modifier (quantités, ingrédients) et lui demander de les adapter avant de les enregistrer.</div>'
    ;(S.propositions || []).forEach(function (p, k) {
      h += '<div class="rp-item" style="align-items:flex-start"><div class="rp-grow">' + badgeType(p) + (p.nuit ? '<span class="rp-badge" title="Proposée la nuit du ' + esc(p.nuit) + '">🌙 ' + esc(p.nuit) + '</span> ' : '') + '<b>' + esc(p.nom) + '</b> <span class="rp-small">' + esc(MOMENTS[p.moment] || '') + (p.temps ? ' · ' + p.temps + ' min' : '') + '</span>'
      if (p.source) h += '<div class="rp-small"><a href="' + esc(p.source) + '" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> inspirée de ' + esc((p.source.split('/')[2] || '').replace(/^www\./, '')) + '</a></div>'
      h += '<div class="rp-small">' + esc(p.ingredients.map(function (i) { return (i.q !== null ? String(i.q).replace('.', ',') + (i.u && i.u !== 'u' ? ' ' + i.u : '') + ' ' : '') + i.n }).join(' · ')) + '</div>' + noteIA(p) + '</div>'
      h += '<button class="rp-btn sm acc" data-act="ouvrirProposition" data-k="' + k + '"><i class="fas fa-pen"></i> Modifier</button>'
      h += '<button class="rp-btn sm" data-act="garderProposition" data-k="' + k + '"><i class="fas fa-check"></i> Enregistrer</button>'
      h += '<button class="rp-btn sm" data-act="ecarterProposition" data-k="' + k + '" aria-label="écarter"><i class="fas fa-times"></i></button></div>'
    })
    return h + '</div>'
  }

  function vVersionPlan(p) {
    if (!p) return '<div class="rp-small" style="margin:6px 0"><i class="fas fa-spinner fa-spin"></i> Calcul de la version diététicienne…</div>'
    var h = '<div style="border-top:1px solid var(--rp-tile2);margin-top:8px;padding-top:8px">'
    if (p.subs && p.subs.length) h += '<div class="rp-row"><span class="rp-badge warn">🔁 ' + esc(p.subs.join(' · ')) + '</span></div>'
    var col = function (titre, lignes, ecarts, n) {
      var c = '<div class="rp-grow" style="min-width:200px"><div class="rp-lbl">' + titre + ' · 1 portion</div>'
      if (n) c += '<div class="rp-small"><i class="fas fa-fire-alt"></i> ' + nutriCourt(n) + '</div>' + nutriManque(n)
      if (ecarts && ecarts.length) c += '<div class="rp-small" style="color:var(--rp-bad)">Hors plan : ' + esc(ecarts.join(', ')) + '</div>'
      c += '<ul style="margin:4px 0 0 16px;padding:0;font-size:13px">'
      lignes.forEach(function (i) { c += '<li>' + ingTxt(i, 1) + (i.ajout ? ' <span class="rp-small">(ajouté pour le plan)</span>' : '') + igTxt(i) + '</li>' })
      return c + '</ul>' + poeleeTxt(lignes) + '</div>'
    }
    h += '<div class="rp-flex" style="align-items:flex-start;gap:12px;flex-wrap:wrap">'
    if (p.midi.length) h += col('Midi', p.midi, p.ecarts_midi, p.nutri_midi)
    if (p.soir.length) h += col('Soir' + (p.ig_soir === 2 ? ' · <span class="rp-badge warn" title="Féculent à index glycémique élevé qu\'on ne peut pas remplacer sans changer le plat : rarement proposé le soir">IG élevé</span>' : ''), p.soir, p.ecarts_soir, p.nutri_soir)
    if (!p.soir.length) h += '<div class="rp-small rp-grow">Pas le soir (protéine riche : midi seulement).</div>'
    h += '</div>'
    if (p.etapes) h += '<div class="rp-lbl" style="margin-top:6px">Préparation</div><div style="white-space:pre-line;font-size:13px">' + esc(p.etapes) + '</div>'
    h += '<div class="rp-small" style="margin-top:4px"><i class="fas fa-info-circle"></i> Suis les quantités ci-dessus plutôt que celles écrites dans les étapes.</div>'
    return h + '</div>'
  }
  function tuileCandidats() {
    var l = S.candidats
    var h = '<div class="rp-tile"><div class="rp-h">🥗 Recettes qui peuvent être une entrée <span class="rp-grow"></span><button class="rp-btn sm" data-act="fermerCandidats"><i class="fas fa-times"></i></button></div>'
    if (l === 'charge') return h + '<div class="rp-small">Recherche…</div></div>'
    if (!l.length) return h + '<div class="rp-small">Rien de plus à ranger : salades, crudités et soupes du carnet sont déjà classées.</div></div>'
    h += '<div class="rp-small" style="margin-bottom:6px">« Entrée » : la recette rejoint les entrées et sort des plats (elle ne sera plus servie comme plat principal). « Non » : elle reste où elle est et ne sera plus proposée ici.</div>'
    l.forEach(function (c) {
      h += '<div class="rp-flex" style="margin:4px 0"><span class="rp-grow">' + (TYPE_ICONE[c.type] || '') + ' ' + esc(c.nom)
      if (c.avec.length) h += ' <span class="rp-small" style="color:var(--rp-warn)">(contient ' + esc(c.avec.join(' et ')) + ' : plutôt un plat, à alléger si tu la ranges en entrée)</span>'
      h += '</span><button class="rp-btn sm acc" data-act="classerEntree" data-id="' + c.id + '" data-choix="entree">🥗 Entrée</button><button class="rp-btn sm" data-act="classerEntree" data-id="' + c.id + '" data-choix="ignorer">Non</button></div>'
    })
    return h + '</div>'
  }
  function vRecettes() {
    var h = ''
    if (S.candidats) h += tuileCandidats()
    if (S.editRecette) h += formRecette()
    h += tuileProposer()
    h += '<div class="rp-row" style="margin:0 0 10px">'
    h += '<input class="rp-grow" data-chg="filtre" placeholder="Rechercher une recette" value="' + esc(S.filtre) + '">'
    h += '<select data-chg="filtreAvis">' + [['toutes', 'Toutes'], ['aimees', 'Aimées ♥'], ['plaisir', 'Plaisir 🎉'], ['gamelle', 'En gamelle 🥡'], ['claude', 'Écrites par l\'IA'], ['refusees', 'Refusées']].map(function (o) { return '<option value="' + o[0] + '"' + (S.filtreAvis === o[0] ? ' selected' : '') + '>' + o[1] + '</option>' }).join('') + '</select>'
    h += '<select data-chg="filtreType">' + [['tous', 'Plats et éléments'], ['plat', '🍽 Plats complets'], ['proteine', '🍗 Protéines'], ['legume', '🥦 Légumes'], ['feculent', '🍚 Féculents'], ['sauce', '🥫 Sauces'], ['entree', '🥗 Entrées'], ['assemblage', '🧩 Assemblages']].map(function (o) { return '<option value="' + o[0] + '"' + (S.filtreType === o[0] ? ' selected' : '') + '>' + o[1] + '</option>' }).join('') + '</select>'
    h += '<button class="rp-btn acc" data-act="newRecette"><i class="fas fa-plus"></i> Nouvelle recette</button>'
    h += '<button class="rp-btn" data-act="repererEntrees" title="Liste les recettes du carnet qui peuvent servir d\'entrée (salades, crudités, soupes…) pour les ranger en « Entrée »"><i class="fas fa-leaf"></i> Repérer les entrées</button>'
    if ((S.data.claude || {}).ok) h += '<button class="rp-btn" data-act="relierSauces" title="L\'IA relit tes recettes : une sauce faite dans la recette devient ta sauce maison au même goût, et un plat sec ou fade (grillé, vapeur) reçoit la sauce qui va le mieux"><i class="fas fa-tint"></i> Relier aux sauces</button>'
    h += '<button class="rp-btn" data-act="exporterRecettes" title="Télécharger ton carnet (pour l\'ajouter sur un autre Jeedom)"><i class="fas fa-file-export"></i> Exporter</button>'
    h += '<button class="rp-btn" data-act="importerRecettes" title="Ajouter un carnet exporté : les recettes déjà présentes ne sont pas doublées"><i class="fas fa-file-import"></i> Importer</button>'
    h += '<input type="file" id="rp-import" accept=".json,application/json" style="display:none"></div>'
    var f = S.filtre.toLowerCase()
    var list = S.data.recettes.filter(function (r) {
      var t = r.type || 'plat'
      if (r.statut === 'archive') return false
      if (S.filtreType === 'tous' ? t === 'assemblage' && r.origine === 'auto' : t !== S.filtreType) return false
      if (f && r.nom.toLowerCase().indexOf(f) < 0) return false
      if (S.filtreAvis === 'aimees' && parseInt(r.avis, 10) !== 1) return false
      if (S.filtreAvis === 'refusees' && parseInt(r.avis, 10) !== -1) return false
      if (S.filtreAvis === 'plaisir' && parseInt(r.plaisir || 0, 10) !== 1) return false
      if (S.filtreAvis === 'claude' && r.origine !== 'claude') return false
      if (S.filtreAvis === 'gamelle' && !gamelleOk(r)) return false
      return true
    })
    h = tuileRecettes() + h
    if (!list.length) h += '<div class="rp-tile rp-small">Aucune recette pour ce filtre. <button class="rp-btn sm" data-act="importBase">Importer les recettes de base</button></div>'
    var total = list.length
    var nbMax = S.nbRec || 40
    list = list.slice(0, nbMax) // 400 recettes d'un coup alourdissent la tablette : affichage par paquets
    h += '<div class="rp-small" style="margin:0 0 6px">' + total + ' recette(s)' + (total > list.length ? ', ' + list.length + ' affichées' : '') + '</div>'
    h += '<div class="rp-g2">'
    list.forEach(function (r) {
      var a = parseInt(r.avis, 10)
      h += '<div class="rp-tile' + (a === -1 ? ' bad' : '') + '">'
      h += '<div class="rp-flex"><div class="rp-name rp-grow">' + esc(r.nom_adapte || r.nom) + (parseInt(r.plaisir || 0, 10) === 1 ? ' 🎉' : '') + (gamelleOk(r) ? ' <span title="Se met en gamelle">🥡</span>' : '') + (a === 1 ? ' <i class="fas fa-heart" style="color:var(--rp-bad)"></i>' : '') + '</div>' + stars(r) + '</div>'
      var el = estElement(r), ass = r.type === 'assemblage'
      h += '<div class="rp-lbl">' + badgeType(r) + '<span class="rp-badge' + '' + '">' + (ORIGINES[r.origine] || 'Perso') + '</span> ' + (el && r.type !== 'proteine' ? '' : esc(S.data.proteines[r.proteine] || '')) + ' · ' + MOMENTS[r.moment] + (r.temps ? ' · ' + r.temps + ' min' : '') + ' · faite ' + r.nb_fait + ' fois' + (r.derniere_date ? ' (dernière : ' + dateFr(r.derniere_date) + ')' : '') + '</div>'
      if (r.alertes.length) h += '<div class="rp-row">' + r.alertes.map(function (x) { return '<span class="rp-badge bad">' + esc(x) + '</span>' }).join('') + '</div>'
      if (r.subs && r.subs.length) h += '<div class="rp-row">' + subsBadge(r) + '</div>'
      var liee = (S.data.sauces_liees || {})[r.id]
      if (liee) h += '<div class="rp-row"><span class="rp-badge">🥫 Sauce maison : ' + esc(liee) + '</span><button class="rp-btn sm" data-act="delierSauce" data-id="' + r.id + '" title="Remettre la recette comme avant (sa propre sauce)"><i class="fas fa-undo"></i> Délier</button></div>'
      if (!el && r.ecarts && r.ecarts.length) h += '<div class="rp-row"><span class="rp-badge bad" title="Même après l\'ajustement automatique des quantités, cette recette ne respecte pas le plan : elle n\'est pas proposée. Modifie les ingrédients.">Hors plan diététicienne : ' + esc(r.ecarts.join(', ')) + '</span></div>'
      var rid = parseInt(r.id, 10)
      if (S.voirPlan === rid) h += vVersionPlan(S.plan && S.plan.id === rid ? S.plan : null)
      h += blocVerif(r)
      h += '<div class="rp-row">'
      if (!el) h += '<button class="rp-btn sm' + (S.voirPlan === rid ? ' on' : '') + '" data-act="voirPlan" data-id="' + r.id + '" title="Quantités pour 1 portion au plan de la diététicienne, aliments que tu n\'aimes pas remplacés"><i class="fas fa-balance-scale"></i> Version diét</button>'
      h += '<button class="rp-btn sm' + (a === 1 ? ' on' : '') + '" data-act="avis" data-id="' + r.id + '" data-avis="' + (a === 1 ? 0 : 1) + '"><i class="fas fa-thumbs-up"></i></button>'
      h += '<button class="rp-btn sm' + (a === -1 ? ' off' : '') + '" data-act="avis" data-id="' + r.id + '" data-avis="' + (a === -1 ? 0 : -1) + '"><i class="fas fa-thumbs-down"></i></button>'
      if (!ass) h += '<button class="rp-btn sm" data-act="editRecette" data-id="' + r.id + '"><i class="fas fa-pen"></i> Modifier</button>'
      if ((S.data.claude || {}).ok && !el) {
        h += S.verifEnCours === rid
          ? '<button class="rp-btn sm" disabled><i class="fas fa-spinner fa-spin"></i> ' + esc(IA()) + ' vérifie…</button>'
          : '<button class="rp-btn sm" data-act="verifier" data-id="' + r.id + '" title="L\'IA vérifie la recette par rapport au plan de la diététicienne et conseille midi, soir ou les deux"><i class="fas fa-user-md"></i> Vérifier</button>'
      }
      if (r.source) h += '<a class="rp-btn sm" href="' + esc(r.source) + '" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> Source</a>'
      h += '<span class="rp-grow"></span><button class="rp-btn sm" data-act="delRecette" data-id="' + r.id + '"><i class="fas fa-trash"></i></button>'
      h += '</div></div>'
    })
    h += '</div>'
    if (total > list.length) h += '<div class="rp-row" style="justify-content:center"><button class="rp-btn" data-act="plusRecettes"><i class="fas fa-chevron-down"></i> Voir ' + Math.min(40, total - list.length) + ' de plus (' + (total - list.length) + ' restantes)</button></div>'
    return h
  }

  var VERDICTS = { conforme: ['ok', 'check-circle', 'Conforme au plan'], a_ameliorer: ['', 'exclamation-circle', 'À améliorer'], non_conforme: ['bad', 'times-circle', 'Non conforme'] }
  function blocVerif(r) {
    var v = (S.data.verifications || {})[r.id]
    if (!v) return ''
    var vd = VERDICTS[v.verdict] || VERDICTS.a_ameliorer
    var rid = parseInt(r.id, 10)
    var h = '<div class="rp-row" style="cursor:pointer" data-act="voirVerif" data-id="' + r.id + '"><span class="rp-badge ' + vd[0] + '"><i class="fas fa-' + vd[1] + '"></i> ' + vd[2] + '</span>'
    h += '<span class="rp-small">vérifié par l\'IA le ' + esc(v.date || '') + ' · conseillé : ' + esc(MOMENTS[v.moment_conseille] || v.moment_conseille) + ' <i class="fas fa-chevron-' + (S.voirVerif === rid ? 'up' : 'down') + '"></i></span></div>'
    if (S.voirVerif !== rid) return h
    h += '<div class="rp-tile" style="background:var(--rp-tile2);margin:4px 0">'
    if (v.resume) h += '<div style="margin-bottom:4px">' + esc(v.resume) + '</div>'
    var ic = { ok: ['check', 'var(--rp-ok)'], attention: ['exclamation-triangle', '#e0a800'], probleme: ['times', 'var(--rp-bad)'] }
    ;(v.points || []).forEach(function (p) {
      var c = ic[p.type] || ic.attention
      h += '<div class="rp-small" style="margin:2px 0"><i class="fas fa-' + c[0] + '" style="color:' + c[1] + ';width:16px"></i> ' + esc(p.texte) + '</div>'
    })
    h += '<div class="rp-small" style="margin-top:6px"><i class="fas fa-clock"></i> <b>Moment conseillé : ' + esc(MOMENTS[v.moment_conseille] || v.moment_conseille) + '</b>' + (v.pourquoi_moment ? ' — ' + esc(v.pourquoi_moment) : '') + '</div>'
    h += '<div class="rp-row" style="margin-top:6px">'
    if (v.moment_conseille && v.moment_conseille !== r.moment) h += '<button class="rp-btn sm acc" data-act="appliquerMoment" data-id="' + r.id + '" data-moment="' + esc(v.moment_conseille) + '"><i class="fas fa-check"></i> Passer en « ' + esc(MOMENTS[v.moment_conseille] || v.moment_conseille) + ' »</button>'
    if (v.correction) h += '<button class="rp-btn sm acc" data-act="voirCorrection" data-id="' + r.id + '"><i class="fas fa-magic"></i> Voir la recette corrigée</button>'
    h += '</div></div>'
    return h
  }

  /** Ce que l'IA sait de moi : notes envoyées avec chaque demande, tenues à jour par l'agent */
  function tuileMemoire() {
    var notes = S.data.memoire || []
    var h = '<div class="rp-tile" id="rp-memoire"><div class="rp-h"><i class="fas fa-brain"></i> Ce que l\'IA sait de moi</div>'
    h += '<div class="rp-small" style="margin-bottom:6px">L\'IA n\'a pas de mémoire : ces notes lui sont envoyées à chaque demande. L\'agent les tient à jour d\'après tes retours (repas remplacés, notes, ♥, commentaires). ✓ = tu valides : l\'agent ne la changera plus. Le régime et le plan passent toujours avant.</div>'
    if (!notes.length) h += '<div class="rp-small"><i>Rien pour l\'instant : l\'agent notera ce qu\'il apprend au fil des semaines.</i></div>'
    notes.forEach(function (n) {
      var moi = n.source === 'moi'
      h += '<div class="rp-item" style="align-items:flex-start">'
      h += '<span class="rp-badge' + (moi ? ' ok' : '') + '" title="' + (moi ? 'Écrite ou validée par toi' : 'Notée par l\'IA') + '">' + (moi ? '👤' : '🤖') + '</span>'
      if (S.editMemoire === n.id) {
        h += '<input class="rp-grow" id="rp-mem-txt" value="' + esc(n.texte) + '"><button class="rp-btn sm acc" data-act="memoireOk" data-id="' + n.id + '"><i class="fas fa-check"></i></button>'
      } else {
        h += '<div class="rp-grow">' + esc(n.texte) + (n.preuve ? '<div class="rp-small" style="opacity:.7">' + esc(n.preuve) + ' · ' + esc(n.date || '') + '</div>' : '') + '</div>'
        if (!moi) h += '<button class="rp-btn sm" data-act="memoireValider" data-id="' + n.id + '" title="C\'est juste : je valide"><i class="fas fa-check"></i></button>'
        h += '<button class="rp-btn sm" data-act="memoireEdit" data-id="' + n.id + '" title="Corriger"><i class="fas fa-pen"></i></button>'
      }
      h += '<button class="rp-btn sm" data-act="memoireDel" data-id="' + n.id + '" title="Faux : oublier"><i class="fas fa-times"></i></button></div>'
    })
    h += '<div class="rp-row"><input class="rp-grow" id="rp-mem-new" placeholder="Ex. je préfère le poisson le week-end"><button class="rp-btn" data-act="memoireAdd"><i class="fas fa-plus"></i> Ajouter</button></div>'
    return h + '</div>'
  }

  function vGouts() {
    var d = S.data
    var pr = d.prefs
    function bloc(type, titre, icone, cls, ph) {
      var h = '<div class="rp-tile"><div class="rp-h"><i class="fas fa-' + icone + '"></i> ' + titre + '</div><div>'
      d.gouts.filter(function (g) { return g.type === type }).forEach(function (g) {
        if (type === 'naime_pas') {
          h += '<div class="rp-item"><span class="rp-chip">' + esc(g.nom) + ' <i class="fas fa-times" data-act="delGout" data-id="' + g.id + '" aria-label="retirer"></i></span>'
          h += '<span class="rp-small">remplacé par</span><input class="rp-grow" data-remplace="' + g.id + '" value="' + esc(g.remplace || '') + '" placeholder="automatique (même famille)" title="Écris « rien » pour simplement le retirer"></div>'
        } else {
          h += '<span class="rp-chip ' + cls + '">' + esc(g.nom) + ' <i class="fas fa-times" data-act="delGout" data-id="' + g.id + '" aria-label="retirer"></i></span>'
        }
      })
      h += '</div><div class="rp-row"><input class="rp-grow" id="rp-gout-' + type + '" placeholder="' + ph + '">'
      if (type === 'naime_pas') h += '<input class="rp-grow" id="rp-gout-rempl" placeholder="remplacer par (facultatif)">'
      h += '<button class="rp-btn" data-act="addGout" data-type="' + type + '"><i class="fas fa-plus"></i> Ajouter</button></div>'
      h += '<div class="rp-small" id="rp-gouterr-' + type + '" style="color:var(--rp-bad)"></div></div>'
      return h
    }
    var h = '<div class="rp-g2"><div>'
    h += bloc('naime_pas', 'Je n\'aime pas', 'thumbs-down', '', 'Céleri')
    h += bloc('adore', 'J\'adore', 'heart', 'ok', 'Courgettes')
    h += '<div class="rp-small">Un aliment « je n\'aime pas » est remplacé automatiquement dans les recettes : par ton choix s\'il y en a un, sinon par un aliment de la même famille (légume par légume, féculent par féculent…), quantité convertie. Écris « rien » pour juste le retirer. S\'il est le cœur du plat (dans son nom) et sans remplaçant choisi, la recette n\'est pas proposée.</div>'
    h += tuileMemoire()
    h += '</div><div><div class="rp-tile" id="rp-prefs"><div class="rp-h"><i class="fas fa-sliders-h"></i> Préférences</div>'
    h += '<div class="rp-lbl">Temps maximum en semaine : <b id="rp-ts">' + pr.temps_semaine + ' min</b></div><input type="range" min="10" max="90" step="5" data-p="temps_semaine" value="' + pr.temps_semaine + '" class="rp-full">'
    h += '<div class="rp-lbl" style="margin-top:8px">Temps maximum le week-end : <b id="rp-tw">' + pr.temps_we + ' min</b></div><input type="range" min="10" max="120" step="5" data-p="temps_we" value="' + pr.temps_we + '" class="rp-full">'
    h += '<div class="rp-lbl" style="margin-top:8px">Matériel</div><div class="rp-row">'
    Object.keys(MATERIEL).forEach(function (k) {
      h += '<label style="font-weight:normal;margin-right:10px"><input type="checkbox" data-m="' + k + '"' + (pr.materiel.indexOf(k) >= 0 ? ' checked' : '') + '> ' + MATERIEL[k] + '</label>'
    })
    h += '</div><div class="rp-row"><button class="rp-btn acc" data-act="savePrefs"><i class="fas fa-check"></i> Enregistrer</button></div></div>'
    h += '<div class="rp-tile"><div class="rp-h"><i class="fas fa-notes-medical"></i> Conseils de la diététicienne</div><ul class="rp-list">'
    String(d.plan.conseils || '').split('\n').filter(Boolean).forEach(function (c) { h += '<li>' + esc(c) + '</li>' })
    h += '</ul><div class="rp-small" style="margin-top:6px">Suivi du ' + esc(d.plan.date_suivi) + ' · modifiable dans la page du plugin.</div></div>'
    return h + '</div></div>'
  }

  /* ---------- événements ---------- */
  function champs(sel) {
    var o = {}
    root.querySelectorAll(sel + ' [data-f]').forEach(function (el) { o[el.getAttribute('data-f')] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value })
    return o
  }

  root.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-act]')
    if (!b || !root.contains(b)) return
    var a = b.getAttribute('data-act')
    var id = b.getAttribute('data-id')
    var jm = { jour: b.getAttribute('data-jour'), moment: b.getAttribute('data-moment') }
    switch (a) {
      case 'tab': S.tab = b.getAttribute('data-tab'); S.nbRec = 40; render(); break
      case 'voirPlan':
        var idp = parseInt(b.getAttribute('data-id'), 10)
        if (S.voirPlan === idp) { S.voirPlan = null; render(); break }
        S.voirPlan = idp; S.plan = null; render()
        api('versionPlan', { id: idp }).then(function (p) { if (S.voirPlan === idp) { S.plan = p; render() } }, function () { S.voirPlan = null; render() })
        break
      case 'plusRecettes': S.nbRec = (S.nbRec || 40) + 40; render(); break
      case 'semaine':
        var dir = parseInt(b.getAttribute('data-dir'), 10)
        S.offset = dir === 0 ? 0 : Math.min(0, S.offset + dir)
        load(); break
      case 'ouvrir': var k = b.getAttribute('data-key'); S.open[k] = !S.open[k]; render(); break
      case 'valider': act('valider', jm); break
      case 'annuler': act('annuler', jm); break
      case 'changer': act('changer', jm); break
      case 'changerEntree': act('changerEntree', jm); break
      case 'sansEntree': act('setEntree', { jour: jm.jour, moment: jm.moment, valeur: 0 }); break
      case 'entreeAuto': act('setEntree', { jour: jm.jour, moment: jm.moment, valeur: 'auto' }); break
      case 'repererEntrees':
        S.candidats = 'charge'; render()
        api('candidatsEntree', {}).then(function (l) { S.candidats = l; render() }, function () { S.candidats = null; render() })
        break
      case 'fermerCandidats': S.candidats = null; render(); break
      case 'classerEntree':
        var cid = parseInt(id, 10)
        if (Array.isArray(S.candidats)) S.candidats = S.candidats.filter(function (c) { return c.id !== cid })
        act('classerEntree', { id: cid, choix: b.getAttribute('data-choix') })
        break
      case 'gamelle': act('setGamelle', { jour: b.getAttribute('data-jour'), nb: b.getAttribute('data-nb') }); break
      case 'avis': act('avisRecette', { id: id, avis: b.getAttribute('data-avis') }); break
      case 'note': act('noteRecette', { id: id, note: b.getAttribute('data-note') }); break
      case 'qty': act('addQty', { id: id, delta: b.getAttribute('data-d') }); break
      case 'editStock':
        S.editStock = S.data.stock.filter(function (s) { return s.id == id })[0] || null
        render(); window.scrollTo(0, 0); break
      case 'cancelStock': S.editStock = null; render(); break
      case 'saveStock':
        var st = champs('#rp-stockform')
        if (!st.nom.trim()) { root.querySelector('#rp-stockerr').textContent = 'Entre le nom du produit'; return }
        if (S.editStock) st.id = S.editStock.id
        api('saveStock', { stock: JSON.stringify(st) }).then(function () { S.editStock = null; return load() })
        break
      case 'delStock': confirmer('Supprimer ce produit du stock ?', function () { act('delStock', { id: id }) }); break
      case 'verifier':
        var vid = parseInt(b.getAttribute('data-id'), 10)
        S.verifEnCours = vid; render()
        apiIA('verifier', { id: vid }).then(function (v) {
          S.verifEnCours = null
          S.data.verifications = S.data.verifications || {}
          S.data.verifications[vid] = v
          S.voirVerif = vid; render()
        }, function () { S.verifEnCours = null; render() })
        break
      case 'voirVerif':
        var wid = parseInt(b.getAttribute('data-id'), 10)
        S.voirVerif = S.voirVerif === wid ? null : wid; render(); break
      case 'appliquerMoment':
        api('setMomentRecette', { id: b.getAttribute('data-id'), moment: b.getAttribute('data-moment') }).then(function () { alerte('Moment de la recette modifié', 'success'); return load() })
        break
      case 'voirCorrection':
        var cv = S.data.verifications[b.getAttribute('data-id')]
        S.editRecette = JSON.parse(JSON.stringify(cv.correction))
        S.noteIA = { changements: cv.resume, adaptations: cv.correction.adaptations || [], ecarts: cv.correction.ecarts || [] }
        S.demande = ''; render(); window.scrollTo(0, 0); break
      case 'newRecette': S.editRecette = { proteine: 'volaille', moment: 'tous', ingredients: [] }; S.noteIA = null; S.demande = ''; render(); window.scrollTo(0, 0); break
      case 'proposerIA':
        var pq = champs('#rp-proposer')
        S.envie = pq.envie
        S.iaEnCours = true; render()
        S.typeProp = pq.type || 'plat'
        apiIA('proposer', { envie: pq.envie, nb: pq.nb, moment: pq.moment, type: S.typeProp }).then(function (l) {
          S.iaEnCours = false
          var neuves = (l || []).filter(function (p) { return !p.uid || !(S.propositions || []).some(function (x) { return x.uid === p.uid }) })
          S.propositions = neuves.concat(S.propositions || []); render()
        }, function () { S.iaEnCours = false; render() })
        break
      case 'ouvrirProposition':
        var pk = parseInt(b.getAttribute('data-k'), 10)
        S.editRecette = JSON.parse(JSON.stringify(S.propositions[pk])); S.editRecette.propK = pk
        S.noteIA = S.editRecette; S.demande = ''; render(); window.scrollTo(0, 0); break
      case 'ecarterProposition': retirerProposition(parseInt(b.getAttribute('data-k'), 10)); render(); break
      case 'garderProposition':
        var gk = parseInt(b.getAttribute('data-k'), 10)
        var gp = S.propositions[gk]
        var gr = { nom: gp.nom, moment: gp.moment, proteine: gp.proteine, temps: gp.temps, ingredients_txt: ingLignes(gp.ingredients), etapes: gp.etapes, gamelle: gp.gamelle, plaisir: gp.plaisir, origine: 'claude', commentaire: gp.changements || '', source: gp.source || '', type: gp.type || 'plat', famille: gp.famille || '' }
        api('saveRecette', { recette: JSON.stringify(gr) }).then(function () { retirerProposition(gk); alerte('Recette enregistrée', 'success'); return load() })
        break
      case 'adapterIA':
        var ar = champs('#rp-recform')
        S.demande = (root.querySelector('#rp-demande') || {}).value || ''
        if (S.editRecette.id) ar.id = S.editRecette.id
        var garde = { id: S.editRecette.id, origine: S.editRecette.origine, propK: S.editRecette.propK, source: ar.source, commentaire: ar.commentaire }
        S.editRecette = Object.assign({}, S.editRecette, ar, { ingredients: (ar.ingredients_txt || '').split('\n').filter(function (x) { return x.trim() }).map(function (x) { return { q: null, u: '', n: x.trim() } }) })
        S.iaEnCours = true; render()
        apiIA('adapter', { recette: ar, demande: S.demande }).then(function (p) {
          S.iaEnCours = false
          S.editRecette = Object.assign({}, p, garde, { origine: garde.id ? garde.origine : 'claude' })
          S.noteIA = p; render()
        }, function () { S.iaEnCours = false; render() })
        break
      case 'editRecette':
        S.editRecette = JSON.parse(JSON.stringify(S.data.recettes.filter(function (r) { return r.id == id })[0] || null))
        S.noteIA = null; S.demande = ''
        render(); window.scrollTo(0, 0); break
      case 'cancelRecette': S.editRecette = null; S.noteIA = null; render(); break
      case 'saveRecette':
        var r = champs('#rp-recform')
        if (!r.nom.trim()) { root.querySelector('#rp-recerr').textContent = 'Entre le nom de la recette'; return }
        if (S.editRecette && S.editRecette.id) r.id = S.editRecette.id
        if (S.editRecette && !S.editRecette.id && S.editRecette.origine === 'claude') r.origine = 'claude'
        var pkS = S.editRecette ? S.editRecette.propK : undefined
        api('saveRecette', { recette: JSON.stringify(r) }).then(function () {
          if (pkS !== undefined && S.propositions) retirerProposition(pkS)
          S.editRecette = null; S.noteIA = null; return load()
        })
        break
      case 'delRecette': confirmer('Supprimer cette recette ?', function () { act('delRecette', { id: id }) }); break
      case 'servirComposition':
        var cp = S.composer
        api('composer', { p: cp.p, l: cp.l, f: cp.f, s: cp.s || 0, jour: cp.jour, moment: cp.moment }).then(function () { S.composer = null; alerte('Repas composé et mis au menu', 'success'); return load() })
        break
      case 'annulerComposition': S.composer = null; render(); break
      case 'memoireAdd':
        var mt = (root.querySelector('#rp-mem-new') || {}).value || ''
        if (mt.trim()) act('memoireAjouter', { texte: mt.trim() })
        break
      case 'memoireEdit': S.editMemoire = b.getAttribute('data-id'); render(); break
      case 'memoireOk':
        var me = (root.querySelector('#rp-mem-txt') || {}).value || ''
        S.editMemoire = null
        act('memoireModifier', { id: b.getAttribute('data-id'), texte: me })
        break
      case 'memoireValider': act('memoireValider', { id: b.getAttribute('data-id') }); break
      case 'memoireDel': confirmer('Oublier cette note ?', function () { act('memoireSupprimer', { id: b.getAttribute('data-id') }) }); break
      case 'addGout':
        var type = b.getAttribute('data-type')
        var inp = root.querySelector('#rp-gout-' + type)
        if (!inp.value.trim()) { root.querySelector('#rp-gouterr-' + type).textContent = 'Entre un aliment d\'abord'; return }
        var rempl = root.querySelector('#rp-gout-rempl')
        act('addGout', { nom: inp.value.trim(), type: type, remplace: (type === 'naime_pas' && rempl) ? rempl.value.trim() : '' }); break
      case 'delGout': act('delGout', { id: id }); break
      case 'genererSemaine':
        var ecr = b.getAttribute('data-ecraser')
        var go = function () {
          b.disabled = true
          api('genererSemaine', { offset: S.offset, ecraser: ecr, courses: 1 }).then(function (txt) { alerte(txt, 'success'); return load() }, function () { b.disabled = false })
        }
        if (ecr === '1') confirmer('Remplacer tous les repas non mangés de cette semaine ?', go); else go()
        break
      case 'menuIA':
        confirmer(IA() + ' va choisir les repas pas encore mangés de cette semaine (les repas déjà décidés à la main sont remplacés aussi). Continuer ?', function () {
          b.disabled = true
          apiIA('semaine', { offset: S.offset, refaire: 1 }).then(function (r) { alerte(r.txt, 'success'); return load() }, function () { b.disabled = false })
        })
        break
      case 'genererCourses': act('genererCourses', { semaine: S.data.semaine.debut }); break
      case 'coursesIA':
        b.disabled = true
        apiIA('courses', { offset: S.offset }).then(function (r) { alerte(r.txt, 'success'); return load() }, function () { b.disabled = false })
        break
      case 'aliasDel': act('aliasSupprimer', { cle: b.getAttribute('data-cle') }); break
      case 'cocher':
        act('cocher', { id: id }); break
      case 'achat': S.achatId = id; render(); break
      case 'achatAnnuler': S.achatId = null; render(); break
      case 'cocherAchat':
        var ca = champs('#rp-achat')
        S.achatId = null
        act('cocher', { id: id, achat: ca.achat, achat_u: ca.achat_u }); break
      case 'congeler': act('congeler', { id: id, q: b.getAttribute('data-q') }); break
      case 'condDel': act('condSupprimer', { cle: b.getAttribute('data-cle') }); break
      case 'condAdd':
        var cd = champs('#rp-cond')
        if (!cd.nom.trim() || !(parseFloat(cd.q) > 0)) { root.querySelector('#rp-conderr').textContent = 'Entre le produit et la taille du paquet'; return }
        act('condAjouter', cd); break
      case 'decocher': act('decocher', { id: id }); break
      case 'delCourse': act('delCourse', { id: id }); break
      case 'ajouterCourse':
        var ac = champs('#rp-addcourse')
        if (!ac.nom.trim()) { root.querySelector('#rp-courseerr').textContent = 'Entre un article d\'abord'; return }
        ac.semaine = S.data.semaine.debut
        act('ajouterCourse', ac); break
      case 'importBase': act('importRecettesBase', {}); break
      case 'relierSauces':
        b.disabled = true
        apiIA('sauces', { max: 8 }).then(function (r) { alerte(r.txt, 'success'); return load() }, function () { b.disabled = false })
        break
      case 'delierSauce': act('delierSauce', { id: id }); break
      case 'exporterRecettes':
        api('exporterRecettes', {}).then(function (d) {
          var blob = new Blob([JSON.stringify(d, null, 1)], { type: 'application/json' })
          var a = document.createElement('a')
          a.href = URL.createObjectURL(blob)
          a.download = 'repas-carnet-' + d.date.slice(0, 10) + '.json'
          a.target = '_blank'
          a.setAttribute('data-jeedom-ignore', '1')
          // clic qui ne remonte pas : sinon Jeedom l'intercepte et essaie d'ouvrir le lien comme une page
          a.dispatchEvent(new MouseEvent('click', { bubbles: false, cancelable: true, view: window }))
          setTimeout(function () { URL.revokeObjectURL(a.href) }, 30000)
          alerte(d.recettes.length + ' recette(s) exportée(s)', 'success')
        })
        break
      case 'importerRecettes':
        var fi = root.querySelector('#rp-import')
        fi.onchange = function () {
          var file = fi.files && fi.files[0]
          if (!file) return
          var rd = new FileReader()
          rd.onload = function () {
            api('importerRecettes', { donnees: rd.result }).then(function (n) {
              alerte(n.ajoutees + ' recette(s) ajoutée(s), ' + n.avis + ' avis repris, ' + n.deja + ' déjà présente(s)', 'success')
              return load()
            })
          }
          rd.readAsText(file)
        }
        fi.value = ''
        fi.click()
        break
      case 'viderSemaine':
        confirmer('Effacer tous les repas de cette semaine (et sa liste de courses non cochée) ? Les repas déjà mangés sont annulés et leurs ingrédients remis au frigo.', function () {
          api('viderMenus', { debut: S.data.semaine.debut, fin: S.data.semaine.fin }).then(function (n) { alerte(n + ' repas effacé(s)', 'success'); return load() })
        })
        break
      case 'savePrefs':
        var p = { materiel: [] }
        root.querySelectorAll('#rp-prefs [data-p]').forEach(function (el) { p[el.getAttribute('data-p')] = parseInt(el.value, 10) })
        root.querySelectorAll('#rp-prefs [data-m]').forEach(function (el) { if (el.checked) p.materiel.push(el.getAttribute('data-m')) })
        api('savePrefs', { prefs: JSON.stringify(p) }).then(function () { alerte('Préférences enregistrées', 'success'); return load() })
        break
    }
  })

  root.addEventListener('change', function (ev) {
    if (ev.target.hasAttribute && ev.target.hasAttribute('data-remplace')) {
      act('setRemplace', { id: ev.target.getAttribute('data-remplace'), remplace: ev.target.value.trim() })
      return
    }
    var el = ev.target
    var c = el.getAttribute('data-chg')
    if (!c) return
    if (c === 'setMenu') {
      if (el.value === '-1') { S.composer = { jour: el.getAttribute('data-jour'), moment: el.getAttribute('data-moment') }; S.tab = 'semaine'; render(); window.scrollTo(0, 0); return }
      act('setMenu', { jour: el.getAttribute('data-jour'), moment: el.getAttribute('data-moment'), recette_id: el.value })
    }
    if (c === 'filtreType') { S.filtreType = el.value; S.nbRec = 40; render() }
    if (c === 'compose') { S.composer[el.getAttribute('data-k')] = el.value; render() }
    if (c === 'entree') act('setEntree', { jour: el.getAttribute('data-jour'), moment: el.getAttribute('data-moment'), valeur: el.value })
    if (c === 'couverts') act('setCouverts', { jour: el.getAttribute('data-jour'), moment: el.getAttribute('data-moment'), valeur: el.value })
    if (c === 'filtreAvis') { S.filtreAvis = el.value; render() }
  })

  root.addEventListener('input', function (ev) {
    var el = ev.target
    if (el.getAttribute('data-chg') === 'filtre') {
      S.filtre = el.value
      var pos = el.selectionStart
      render()
      var n = root.querySelector('[data-chg="filtre"]')
      if (n) { n.focus(); n.setSelectionRange(pos, pos) }
    }
    if (el.getAttribute('data-p') === 'temps_semaine') root.querySelector('#rp-ts').textContent = el.value + ' min'
    if (el.getAttribute('data-p') === 'temps_we') root.querySelector('#rp-tw').textContent = el.value + ' min'
    var err = el.closest('.rp-tile') && el.closest('.rp-tile').querySelector('[id^="rp-gouterr"],#rp-stockerr,#rp-recerr,#rp-courseerr')
    if (err) err.textContent = ''
  })

  /* rafraîchissement automatique (sauf pendant une saisie) */
  if (window.rpRepasTimer) clearInterval(window.rpRepasTimer)
  window.rpRepasTimer = setInterval(function () {
    if (!document.body.contains(root)) { clearInterval(window.rpRepasTimer); return }
    var actif = document.activeElement
    if (S.editRecette || S.editStock || (actif && root.contains(actif) && /INPUT|TEXTAREA|SELECT/.test(actif.tagName))) return
    load()
  }, 60000)

  load()
})()
