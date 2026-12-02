#!/usr/bin/env python3
"""SuperLiga, Liga 2 și Cupa României: cronica fiecărui meci terminat. Rulează la 5 minute, fără AI.

Pornește Claude pentru meciurile terminate la care au trecut cel puțin 2 ore de la START (și cel mult 36),
fără cronică în articole/. Un meci încercat fără succes se reîncearcă la fiecare 15 minute.

Rulare manuală:  python3 mac/liga2.py              (verificare + Claude dacă e cazul)
                 python3 mac/liga2.py --doar-lista  (meciurile care ar primi cronică)
"""
import datetime as dt
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from comun import (DEPOZIT, LIVESCORE, RO, STARE, acum, blocheaza, curl, curl_json, git_pull, incarca, jurnal,
                   ruleaza_claude, salveaza, slug)

INCERCARI = os.path.join(STARE, 'liga2-incercari.json')
MAX_PE_RULARE = 6

# Competițiile cu cronică la fiecare meci: (slug pe site, etichetă, căi LiveScore).
COMPETITII = [
    ('superliga', 'SuperLiga', ['romania/liga-1']),
    ('liga-2', 'Liga 2', ['romania/liga-ii']),
    ('cupa-romaniei', 'Cupa României', ['romania/romania-cup-group-a', 'romania/romania-cup-group-b',
                                        'romania/romania-cup-group-c', 'romania/romania-cup-group-d', 'romania/cup']),
]

# Competițiile fără LiveScore, luate din fluxul SuperScore: (slug pe site, etichetă, pagina competiției pe superscore.live).
SUPERSCORE = [
    ('superliga-feminina', 'Superliga feminină', 'women-superliga/gi7btryj'),
]
SS_FLUX = 'https://scorealarm-stats.freetls.fastly.net/v2/soccer/'


def meciuri_superscore():
    """Meciurile terminate din competițiile SuperScore, în forma folosită mai jos."""
    for comp, eticheta, cale in SUPERSCORE:
        m = re.search(r'[?&]season=([A-Za-z0-9]{10,40})', curl('https://superscore.live/ro-RO/fotbal/competitii/' + cale))
        if not m:
            continue
        d = curl_json(SS_FLUX + 'fixtures/season/rosuperscore/ro-RO?season-id=' + m.group(1))
        for e in (d or {}).get('events', []):
            if e.get('match_state') != 2:
                continue
            sc = {x['type']: x for x in e.get('scores', [])}
            s = sc.get(6) or sc.get(0)
            if not s:
                continue
            start = dt.datetime.fromtimestamp(e['match_date']['seconds'], dt.timezone.utc).astimezone(RO)
            curat = lambda n: re.sub(r'\s*\((F|W)\)\s*$', '', n)
            yield {'comp': comp, 'eticheta': eticheta, 'cale': 'superscore:' + cale, 'eid': e['id'], 'start': start,
                   'gazde': curat(e['team1']['name']), 'oaspeti': curat(e['team2']['name']),
                   'scor': [int(s['team1']), int(s['team2'])], 'runda': (e.get('week') or {}).get('value', ''),
                   'prefix': 'feminin-'}


def evenimente():
    """(slug competiție, etichetă, cale LiveScore, eveniment) pentru toate competițiile urmărite."""
    for comp, eticheta, cai in COMPETITII:
        for cale in cai:
            d = curl_json(LIVESCORE + f'/stage/soccer/{cale}/0?MD=1')
            if not d or not d.get('Stages'):
                continue
            for e in d['Stages'][0].get('Events', []):
                yield comp, eticheta, cale, e


def meciuri_de_scris():
    incercari = incarca(INCERCARI, {})
    noi = []
    vazute = set()
    for comp, eticheta, cale, e in evenimente():
        if e.get('Eid') in vazute:
            continue
        vazute.add(e.get('Eid'))
        if e.get('Eps') not in ('FT', 'AET', 'AP'):
            continue
        try:
            start = dt.datetime.strptime(str(e['Esd'])[:14], '%Y%m%d%H%M%S').replace(tzinfo=dt.timezone.utc).astimezone(RO)
        except (KeyError, ValueError):
            continue
        ore = (acum() - start).total_seconds() / 3600
        if ore < 2 or ore > 36:
            continue
        gazde, oaspeti = e['T1'][0]['Nm'], e['T2'][0]['Nm']
        ident = f"{start:%Y-%m-%d}-{slug(gazde)}-{slug(oaspeti)}"
        if os.path.exists(os.path.join(DEPOZIT, 'articole', ident + '.json')):
            continue
        if acum().timestamp() - incercari.get(ident, 0) < 15 * 60:
            continue
        noi.append({'id': ident, 'eid': e['Eid'], 'start': start.isoformat(), 'runda': e.get('ErnInf', ''),
                    'competitie': comp, 'eticheta': eticheta, 'cale_livescore': cale,
                    'gazde_livescore': gazde, 'oaspeti_livescore': oaspeti,
                    'scor': [int(e['Tr1']), int(e['Tr2'])], 'pauza': [e.get('Trh1'), e.get('Trh2')]})
    for x in meciuri_superscore():
        ore = (acum() - x['start']).total_seconds() / 3600
        if ore < 2 or ore > 36:
            continue
        ident = f"{x['start']:%Y-%m-%d}-{x['prefix']}{slug(x['gazde'])}-{slug(x['oaspeti'])}"
        if os.path.exists(os.path.join(DEPOZIT, 'articole', ident + '.json')):
            continue
        if acum().timestamp() - incercari.get(ident, 0) < 15 * 60:
            continue
        noi.append({'id': ident, 'eid': x['eid'], 'start': x['start'].isoformat(), 'runda': x['runda'],
                    'competitie': x['comp'], 'eticheta': x['eticheta'], 'cale_livescore': x['cale'],
                    'gazde_livescore': x['gazde'], 'oaspeti_livescore': x['oaspeti'], 'scor': x['scor'], 'pauza': [None, None]})
    return noi[:MAX_PE_RULARE]


def main():
    blocare = blocheaza('liga2')
    if not blocare:
        jurnal('liga2', 'O rulare anterioară încă lucrează, ies.')
        return
    git_pull()
    meciuri = meciuri_de_scris()
    if '--doar-lista' in sys.argv:
        for m in meciuri:
            print(m['id'], m['scor'])
        return
    if not meciuri:
        return
    salveaza(os.path.join(STARE, 'liga2-meciuri.json'), meciuri)
    jurnal('liga2', f"{len(meciuri)} meciuri fără cronică: {', '.join(m['id'] for m in meciuri)}. Pornesc Claude.")
    incercari = incarca(INCERCARI, {})
    for m in meciuri:
        incercari[m['id']] = acum().timestamp()
    salveaza(INCERCARI, {k: v for k, v in incercari.items() if acum().timestamp() - v < 7 * 86400})
    ruleaza_claude('liga2', 'prompt-liga2.md', 'Meciurile de azi (și din `.stare-mac/liga2-meciuri.json`):\n' +
                   '\n'.join(f"- {m['id']}: {m['eticheta']} (competitie `{m['competitie']}`, clasament: "
                             f"`{m['cale_livescore']}`), {m['gazde_livescore']} {m['scor'][0]}-{m['scor'][1]} {m['oaspeti_livescore']}, "
                             f"etapa {m['runda']}, start {m['start']}, Eid {m['eid']}" for m in meciuri))


if __name__ == '__main__':
    main()
