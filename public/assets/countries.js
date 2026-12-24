// [ISO, nome, indicativo]. A bandeira é calculada a partir do código do país.
const COUNTRIES = [['MZ','Moçambique','+258'],['PT','Portugal','+351'],['BR','Brasil','+55'],['AO','Angola','+244'],['CV','Cabo Verde','+238'],['GW','Guiné-Bissau','+245'],
  ['ST','São Tomé e Príncipe','+239'],['TL','Timor-Leste','+670'],['ZA','África do Sul','+27'],['ZW','Zimbabwe','+263'],['MW','Malawi','+265'],['TZ','Tanzânia','+255'],
  ['ZM','Zâmbia','+260'],['SZ','Essuatíni','+268'],['LS','Lesoto','+266'],['BW','Botswana','+267'],['NA','Namíbia','+264'],['KE','Quénia','+254'],['UG','Uganda','+256'],
  ['NG','Nigéria','+234'],['GH','Gana','+233'],['EG','Egipto','+20'],['MA','Marrocos','+212'],['DZ','Argélia','+213'],['ES','Espanha','+34'],['FR','França','+33'],
  ['GB','Reino Unido','+44'],['DE','Alemanha','+49'],['IT','Itália','+39'],['NL','Países Baixos','+31'],['BE','Bélgica','+32'],['CH','Suíça','+41'],['IE','Irlanda','+353'],
  ['US','Estados Unidos','+1'],['CA','Canadá','+1'],['CN','China','+86'],['IN','Índia','+91'],['AE','Emirados Árabes Unidos','+971'],['SA','Arábia Saudita','+966'],
  ['JP','Japão','+81'],['AU','Austrália','+61'],['RU','Rússia','+7'],['TR','Turquia','+90']].map(([iso, name, dial]) => ({ iso, name, dial }));
const flag = iso => [...iso].map(ch => String.fromCodePoint(0x1F1E6 + ch.charCodeAt(0) - 65)).join('');
