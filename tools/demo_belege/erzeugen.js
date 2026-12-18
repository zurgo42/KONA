// Erzeugt die Demo-Belege (PDF) fuer die Zahlungsfreigaben der Demo. Aufruf: node erzeugen.js
// (benoetigt Playwright mit Chromium; die fertigen PDFs liegen im Repository, die Demo braucht das Skript nicht.)
// Betraege, Empfaenger, IBAN und Zweck stimmen mit den Vorgaengen in tools/demo_build.php ueberein.
const { chromium } = require('playwright');
const fmt = n => n.toFixed(2).replace('.', ',') + ' €';
const iban = i => i.replace(/(.{4})/g, '$1 ').trim();
const IB = { 1: 'DE89370400440532013000', 2: 'DE02120300000000202051', 3: 'DE75512108001245126199' };

const docs = [
  { f: 'demo-beleg-01.pdf', typ: 'Eigenbeleg', von: 'Carl Controller', adr: 'Musterweg 4, 10115 Berlin', an: 'Demo-Verein e. V.', nr: 'EB-01',
    pos: [['Aufwandsentschädigung Kassenprüfung (Pauschale)', 100]], brutto: 100, ust: 0, iban: IB[2], zweck: 'Aufwandsentschädigung Kassenprüfung',
    hinweis: 'Eigenbeleg ohne Umsatzsteuer. Pauschale laut Beschluss der Mitgliederversammlung.' },
  { f: 'demo-beleg-02.pdf', typ: 'Rechnung', von: 'Hostingdienst Demo GmbH', adr: 'Serverstraße 12, 80331 München', an: 'Demo-Verein e. V.', nr: 'WH-2210',
    pos: [['Webhosting Paket "Verein", 12 Monate', 121.01]], brutto: 144, ust: 19, iban: IB[3], zweck: 'Rechnung WH-2210', frist: 'Zahlbar innerhalb von 14 Tagen ohne Abzug.' },
  { f: 'demo-beleg-03.pdf', typ: 'Reisekostenabrechnung', von: 'Julia Sommer', adr: 'Beispielstraße 7, 50667 Köln', an: 'Demo-Verein e. V.', nr: 'RK-Messe',
    pos: [['Bahnfahrt 2. Klasse Köln - Hannover und zurück', 98.40], ['Übernachtung (1 Nacht) inkl. Frühstück', 89.00]], brutto: 187.40, ust: 0, iban: IB[1],
    zweck: 'Fahrtkosten und Übernachtung Messe', hinweis: 'Fahrkarte und Hotelrechnung liegen der Abrechnung im Original bei.' },
  { f: 'demo-beleg-04.pdf', typ: 'Honorarrechnung', von: 'Dr. Beispiel Beratung', adr: 'Hauptstraße 3, 20095 Hamburg', an: 'Demo-Verein e. V.', nr: 'HR-0417',
    pos: [['Workshop "Führen im Ehrenamt" für Führungskräfte, 1 Tag', 650]], brutto: 650, ust: 0, iban: IB[2], zweck: 'Honorar Workshop Führungskräfte',
    hinweis: 'Gemäß § 19 UStG wird keine Umsatzsteuer berechnet (Kleinunternehmer).' },
  { f: 'demo-beleg-05.pdf', typ: 'Quittung', von: 'Deutsche Post AG', adr: 'Filiale Demo-Stadt', an: 'Demo-Verein e. V.', nr: 'Q-88213',
    pos: [['Briefversand Einladung Mitgliederversammlung, 47 × 0,90 €', 42.30]], brutto: 42.30, ust: 0, iban: IB[1], zweck: 'Porto Einladung Mitgliederversammlung',
    hinweis: 'Postdienstleistungen sind von der Umsatzsteuer befreit.' },
  { f: 'demo-beleg-06.pdf', typ: 'Rechnung', von: 'Softwarehaus Demo AG', adr: 'Technologiepark 1, 70173 Stuttgart', an: 'Demo-Verein e. V.', nr: 'SW-2026-0731',
    pos: [['Wartungsvertrag Vereinssoftware, 2. Halbjahr', 1008.40]], brutto: 1200, ust: 19, iban: IB[3], zweck: 'Wartungsvertrag 2. Halbjahr', frist: 'Zahlbar innerhalb von 30 Tagen.' },
  { f: 'demo-beleg-07.pdf', typ: 'Rechnung', von: 'Mailservice Beispiel', adr: 'Postweg 9, 04109 Leipzig', an: 'Demo-Verein e. V.', nr: 'MB-3-2026',
    pos: [['Konfektionierung und Versand Mitgliederzeitschrift Ausgabe 3', 269.03]], brutto: 320.15, ust: 19, iban: IB[2], zweck: 'Versand Ausgabe 3', frist: 'Zahlbar innerhalb von 14 Tagen.' },
  { f: 'demo-beleg-08.pdf', typ: 'Rechnung', von: 'Landgasthof Demo GmbH', adr: 'Dorfstraße 21, 99084 Erfurt', an: 'Demo-Verein e. V.', nr: '2026-114',
    pos: [['Verpflegung Vorstandsklausur (Speisen, 9 Personen)', 201.50]], brutto: 215.60, ust: 7, iban: IB[2], zweck: 'Rechnung 2026-114 Vorstandsklausur', frist: 'Zahlbar sofort nach Erhalt.' },
  { f: 'demo-beleg-09.pdf', typ: 'Rechnung', von: 'Meetingtools Demo AG', adr: 'Cloudallee 5, 60311 Frankfurt', an: 'Demo-Verein e. V.', nr: 'ML-5521',
    pos: [['Jahreslizenz Videokonferenz-Software, 1 Organisation', 80.67]], brutto: 96, ust: 19, iban: IB[3], zweck: 'Jahreslizenz, Rechnung ML-5521', frist: 'Zahlbar innerhalb von 14 Tagen.' },
  { f: 'demo-beleg-10.pdf', typ: 'Angebot', von: 'Druckerei Beispiel e. K.', adr: 'Setzerweg 2, 90402 Nürnberg', an: 'Demo-Verein e. V.', nr: 'A-2026-0388',
    pos: [['Mitgliederbroschüre, 24 Seiten, 4/4-farbig, Auflage 2000 Stück', 1218.49]], brutto: 1450, ust: 19, iban: IB[1], zweck: 'Auflage 2000 Stück, Angebot vom Vormonat',
    hinweis: 'Dies ist ein Angebot, keine Rechnung. Die Rechnung folgt nach der Lieferung.' },
  { f: 'demo-beleg-11.pdf', typ: 'Rechnung', von: 'Kulturhaus Demo', adr: 'Kulturplatz 1, 01067 Dresden', an: 'Demo-Verein e. V.', nr: 'KH-26-077',
    pos: [['Saalmiete Jahrestreffen, 2 Tage × 190,00 €', 380]], brutto: 380, ust: 0, iban: IB[2], zweck: 'Saalmiete 2 Tage',
    hinweis: 'Vermietung nach § 4 Nr. 12 UStG umsatzsteuerfrei. Grundlage ist der Mietvertrag (liegt dem Verein noch nicht unterschrieben vor).' },
  { f: 'demo-beleg-12.pdf', typ: 'Rechnung', von: 'Landgasthof Demo GmbH', adr: 'Dorfstraße 21, 99084 Erfurt', an: 'Demo-Verein e. V.', nr: '2024-031',
    pos: [['Tagungspauschale Vorstandsklausur, 1 Tag, Raum und Technik', 403.36]], brutto: 480, ust: 19, iban: IB[2], zweck: 'Rechnung 2024-031 Tagungspauschale', frist: 'Zahlbar innerhalb von 14 Tagen.' },
];

function html(d) {
  const netto = d.ust ? d.brutto / (1 + d.ust / 100) : d.brutto;
  const st = d.brutto - d.pos.reduce((a, p) => a + p[1], 0);
  const rows = d.pos.map((p, i) => `<tr><td>${i + 1}</td><td>${p[0]}</td><td class=r>${fmt(p[1])}</td></tr>`).join('');
  const sum = d.ust
    ? `<tr><td></td><td class=r>Nettobetrag</td><td class=r>${fmt(d.pos.reduce((a, p) => a + p[1], 0))}</td></tr>
       <tr><td></td><td class=r>Umsatzsteuer ${d.ust} %</td><td class=r>${fmt(d.brutto - d.pos.reduce((a, p) => a + p[1], 0))}</td></tr>`
    : '';
  return `<!doctype html><meta charset=utf-8><style>
body{font:11pt Arial,Helvetica,sans-serif;color:#222;margin:0;padding:22mm 20mm}
h1{font-size:20pt;margin:0 0 2mm;color:#1f4e79} .abs{font-size:8pt;color:#666;border-bottom:1px solid #aaa;display:inline-block;margin:14mm 0 2mm}
.k{display:flex;justify-content:space-between}.box{background:#f1f5fa;padding:3mm 4mm;font-size:10pt;line-height:1.5}
table{width:100%;border-collapse:collapse;margin-top:10mm}th{background:#1f4e79;color:#fff;text-align:left;padding:2mm}td{padding:2mm;border-bottom:1px solid #ddd}.r{text-align:right}
.sum td{font-weight:bold;border-bottom:none}.zahl{margin-top:12mm;border:1px solid #1f4e79;padding:4mm;font-size:10.5pt;line-height:1.6}
.fuss{position:fixed;bottom:12mm;left:20mm;right:20mm;font-size:8pt;color:#888;border-top:1px solid #ccc;padding-top:2mm}</style>
<div class=k><div><h1>${d.typ}</h1><div>Nr. ${d.nr}</div></div><div class=box><b>${d.von}</b><br>${d.adr}</div></div>
<div class=abs>${d.von} · ${d.adr}</div><div>${d.an}<br>Kasse<br>Demostraße 1<br>12345 Demostadt</div>
<table><tr><th>Pos.</th><th>Leistung</th><th class=r>Betrag</th></tr>${rows}${sum}
<tr class=sum><td></td><td class=r>Gesamtbetrag</td><td class=r>${fmt(d.brutto)}</td></tr></table>
${d.hinweis ? `<p style="font-size:9.5pt;margin-top:8mm">${d.hinweis}</p>` : ''}
<div class=zahl><b>Zahlungsinformation</b><br>Kontoinhaber: ${d.von.replace('Demo-Verein','')}<br>IBAN: ${iban(d.iban)}<br>Verwendungszweck: ${d.zweck}<br>${d.frist || ''}</div>
<div class=fuss>Muster-Beleg für die Demo des Sitzungstools (frei erfunden, keine echte Rechnung).</div>`;
}

(async () => {
  const b = await chromium.launch();
  const pg = await b.newPage();
  for (const d of docs) {
    await pg.setContent(html(d));
    await pg.pdf({ path: __dirname + '/' + d.f, format: 'A4', printBackground: true });
    console.log(d.f);
  }
  await b.close();
})();
