#!/usr/bin/env python3
"""Statisticile SuperLigii (fără inteligență artificială): spectatori, arbitri, cartonașe, goluri, pase decisive.

Citește meciurile terminate din site (/wp-json/fr/v1/date/<id>), cere de la LiveScore pentru fiecare
meci „info” (stadion, spectatori, arbitru) și „incidents” (goluri, pase, cartonașe) și scrie
date/statistici-superliga.json. Meciurile terminate nu se schimbă, deci se țin într-un cache local.
Apoi face commit și push, ca site-ul (care citește fișierul din depozit) să le preia.

Rulare: python3 mac/statistici.py [--fara-git]
"""
import collections
import datetime as dt
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from comun import DEPOZIT, LIVESCORE, STARE, acum, curl_json, jurnal  # noqa: E402

SITE = 'https://fotbalromanesc.ro/wp-json'
IESIRE = os.path.join(DEPOZIT, 'date', 'statistici-superliga.json')
CACHE = os.path.join(STARE, 'statistici-cache.json')
GOL, GOL_PEN, GOL_AUTO, PASA, GALBEN, GALBEN_ROSU, ROSU, PEN_RATAT = 36, 37, 39, 63, 43, 44, 45, 38
CUNOSCUTE = {GOL, GOL_PEN, GOL_AUTO, PASA, GALBEN, GALBEN_ROSU, ROSU, PEN_RATAT, 62}


def nume_arbitru(n):
    return (n or '').strip()


def incidente(d):
    """Aplatizează incidentele: [(repriza, tip, minut, parte(1/2), jucator, fara_jucator, extra)]."""
    rez = []

    def mers(lista, repriza):
        for x in lista or []:
            if 'IT' in x:
                rez.append((repriza, x['IT'], int(x.get('Min') or 0), int(x.get('Nm') or 0), x.get('Pn') or '',
                            bool(x.get('NoP')), x.get('IR') or ''))
            mers(x.get('Incs'), repriza)

    for repriza, lista in (d.get('Incs') or {}).items():
        mers(lista, int(repriza) if str(repriza).isdigit() else 0)
    return rez


def meci_detalii(mid, cache):
    if mid in cache:
        return cache[mid]
    info = curl_json(f'{LIVESCORE}/info/soccer/{mid}?locale=en') or {}
    inc = curl_json(f'{LIVESCORE}/incidents/soccer/{mid}?locale=en') or {}
    if not info and not inc:
        return None
    refs = info.get('Refs') or []
    r = {'stadion': info.get('Vnm') or '', 'oras': info.get('Vcy') or '', 'spectatori': int(info.get('Vsp') or 0),
         'arbitru': nume_arbitru(refs[0].get('Nm')) if refs else '', 'inc': incidente(inc)}
    cache[mid] = r
    return r


def main():
    fara_git = '--fara-git' in sys.argv
    tid = (curl_json(f'{SITE}/wp/v2/competitie?slug=superliga') or [{}])[0].get('id')
    date = curl_json(f'{SITE}/fr/v1/date/{tid}') if tid else None
    if not date or not date.get('meciuri'):
        jurnal('statistici', 'Nu am putut citi meciurile de pe site.')
        return 1
    os.makedirs(STARE, exist_ok=True)
    try:
        cache = json.load(open(CACHE, encoding='utf-8'))
    except (OSError, ValueError):
        cache = {}

    terminate = [m for m in date['meciuri'] if m['stare'] == 'terminat' and m['scor'] and str(m['id']).isdigit()]
    terminate.sort(key=lambda m: m['data'])
    echipe = collections.defaultdict(lambda: collections.Counter())
    jucatori = collections.defaultdict(lambda: collections.Counter())  # (nume, echipa) -> contor
    arbitri = collections.defaultdict(lambda: collections.Counter())
    stadioane = {}
    meciuri_spect = []
    interval = collections.Counter()
    repriza_g = collections.Counter()
    nec = collections.Counter()
    tot = collections.Counter()
    extreme = {'scor': None, 'goluri': None}
    analizate = 0

    for m in terminate:
        det = meci_detalii(str(m['id']), cache)
        if det is None:
            continue
        analizate += 1
        g, o = m['scor']
        ech = {1: m['gazde'], 2: m['oaspeti']}
        tot['meciuri'] += 1
        tot['goluri'] += g + o
        tot['gazde'] += g > o
        tot['egaluri'] += g == o
        tot['oaspeti'] += g < o
        tot['zero_zero'] += g == 0 and o == 0
        if extreme['scor'] is None or abs(g - o) > extreme['scor'][0]:
            extreme['scor'] = (abs(g - o), m)
        if extreme['goluri'] is None or g + o > extreme['goluri'][0]:
            extreme['goluri'] = (g + o, m)
        for p, (gm, gp) in ((1, (g, o)), (2, (o, g))):
            e = echipe[ech[p]]
            e['meciuri'] += 1
            e['goluri_date'] += gm
            e['goluri_primite'] += gp
            e['fara_gol_primit'] += gp == 0
            e['fara_gol_marcat'] += gm == 0
            if p == 1:
                e['acasa_puncte'] += 3 if g > o else (1 if g == o else 0)
                e['acasa_meciuri'] += 1
            else:
                e['deplasare_puncte'] += 3 if o > g else (1 if g == o else 0)
                e['deplasare_meciuri'] += 1
        # stadion și spectatori, la gazde
        if det['stadion']:
            s = stadioane.setdefault(m['gazde'], {'nume': det['stadion'], 'oras': det['oras'], 'meciuri': 0, 'total': 0, 'cu_date': 0, 'max': 0, 'max_meci': None})
            s['nume'], s['oras'] = det['stadion'], det['oras'] or s['oras']
            s['meciuri'] += 1
            if det['spectatori'] > 0:
                s['total'] += det['spectatori']
                s['cu_date'] += 1
                if det['spectatori'] > s['max']:
                    s['max'], s['max_meci'] = det['spectatori'], f"{m['gazde']} - {m['oaspeti']}"
                meciuri_spect.append({'spectatori': det['spectatori'], 'meci': f"{m['gazde']} - {m['oaspeti']}",
                                      'stadion': det['stadion'], 'data': m['data'][:10], 'scor': f'{g}-{o}'})
        a = arbitri[det['arbitru']] if det['arbitru'] else None
        if a is not None:
            a['meciuri'] += 1
        for repriza, tip, minut, parte, jucator, fara, extra in det['inc']:
            if tip not in CUNOSCUTE:
                nec[tip] += 1
            e = echipe[ech.get(parte, '')] if parte in ech else None
            if tip in (GOL, GOL_PEN):
                bucket = min(minut, 89) // 15
                interval[bucket] += 1
                repriza_g[1 if (repriza == 1 or minut <= 45) else 2] += 1
                if minut >= 90:
                    tot['goluri_prelungiri_final'] += 1
                if tip == GOL_PEN:
                    tot['penaltiuri_marcate'] += 1
                    if e is not None:
                        e['penaltiuri_marcate'] += 1
                if jucator and e is not None:
                    jucatori[(jucator, ech[parte])]['goluri'] += 1
                    jucatori[(jucator, ech[parte])]['penaltiuri'] += tip == GOL_PEN
            elif tip == PEN_RATAT:
                tot['penaltiuri_ratate'] += 1
                if e is not None:
                    e['penaltiuri_ratate'] += 1
            elif tip == GOL_AUTO:
                tot['autogoluri'] += 1
            elif tip == PASA and jucator and parte in ech:
                jucatori[(jucator, ech[parte])]['pase'] += 1
            elif tip in (GALBEN, GALBEN_ROSU, ROSU):
                cheie = {GALBEN: 'galbene', GALBEN_ROSU: 'rosii_2galbene', ROSU: 'rosii_directe'}[tip]
                tot[cheie] += 1
                if a is not None:
                    a[cheie] += 1
                if parte in ech:
                    echipe[ech[parte]][cheie] += 1
                    if jucator and not fara:
                        jucatori[(jucator, ech[parte])][cheie] += 1
            elif tip == 62 and extra != 'no_goal':
                pass
        pen_tot = sum(1 for x in det['inc'] if x[1] in (GOL_PEN, PEN_RATAT))
        if a is not None:
            a['penaltiuri'] += pen_tot

    json.dump(cache, open(CACHE, 'w', encoding='utf-8'), ensure_ascii=False)

    def top(cheie, n=15, minim=1):
        lista = [{'nume': k[0], 'echipa': k[1], 'valoare': int(v[cheie]), 'penaltiuri': int(v['penaltiuri']) if cheie == 'goluri' else 0}
                 for k, v in jucatori.items() if v[cheie] >= minim]
        lista.sort(key=lambda x: (-x['valoare'], x['nume']))
        return lista[:n]

    out = {
        'actualizat': acum().isoformat(timespec='minutes'),
        'meciuri_analizate': analizate,
        'total': {k: int(v) for k, v in tot.items()},
        'goluri_pe_interval': [int(interval[i]) for i in range(6)],
        'goluri_pe_repriza': [int(repriza_g[1]), int(repriza_g[2])],
        'cel_mai_mare_scor': extreme['scor'] and {'meci': f"{extreme['scor'][1]['gazde']} {extreme['scor'][1]['scor'][0]}-{extreme['scor'][1]['scor'][1]} {extreme['scor'][1]['oaspeti']}", 'data': extreme['scor'][1]['data'][:10]},
        'cele_mai_multe_goluri': extreme['goluri'] and {'meci': f"{extreme['goluri'][1]['gazde']} {extreme['goluri'][1]['scor'][0]}-{extreme['goluri'][1]['scor'][1]} {extreme['goluri'][1]['oaspeti']}", 'data': extreme['goluri'][1]['data'][:10]},
        'golgheteri': top('goluri', 20),
        'pasatori': top('pase', 15),
        'galbene_jucatori': top('galbene', 12),
        'rosii_jucatori': sorted(
            [{'nume': k[0], 'echipa': k[1], 'valoare': int(v['rosii_2galbene'] + v['rosii_directe'])}
             for k, v in jucatori.items() if v['rosii_2galbene'] + v['rosii_directe'] > 0], key=lambda x: (-x['valoare'], x['nume']))[:12],
        'echipe': {k: {c: int(n) for c, n in v.items()} for k, v in echipe.items() if k},
        'arbitri': sorted(
            [{'nume': k, 'meciuri': int(v['meciuri']), 'galbene': int(v['galbene']),
              'rosii': int(v['rosii_2galbene'] + v['rosii_directe']), 'penaltiuri': int(v['penaltiuri'])}
             for k, v in arbitri.items()], key=lambda x: (-x['meciuri'], x['nume'])),
        'stadioane': {k: v for k, v in stadioane.items()},
        'spectatori_top': sorted(meciuri_spect, key=lambda x: -x['spectatori'])[:10],
        'tipuri_necunoscute': {str(k): int(v) for k, v in nec.items()},
    }
    with open(IESIRE, 'w', encoding='utf-8') as f:
        json.dump(out, f, ensure_ascii=False, indent=1)
        f.write('\n')
    jurnal('statistici', f'{analizate} meciuri analizate; tipuri necunoscute: {dict(nec)}')
    if not fara_git:
        import subprocess
        subprocess.run(['git', '-C', DEPOZIT, 'pull', '-q', '--rebase', 'origin', 'main'], check=False)
        subprocess.run(['git', '-C', DEPOZIT, 'add', 'date/statistici-superliga.json'], check=False)
        if subprocess.run(['git', '-C', DEPOZIT, 'diff', '--cached', '--quiet']).returncode:
            subprocess.run(['git', '-C', DEPOZIT, 'commit', '-q', '-m', 'Date: statistici SuperLiga'], check=False)
            subprocess.run(['git', '-C', DEPOZIT, 'push', '-q', 'origin', 'HEAD:main'], check=False)
    return 0


if __name__ == '__main__':
    sys.exit(main())
