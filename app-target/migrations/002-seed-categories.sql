-- Popola la tassonomia delle categorie di spesa, che nell'applicazione vecchia
-- vive come costante PHP e qui diventa una tabella.
--
-- Ritorno: DELETE FROM wf_categories finché nessuna ricorrenza le nomina (la
-- chiave esterna di wf_recurring lo impedisce altrimenti); con ricorrenze che
-- le nominano il ritorno è il ripristino del backup preso prima del rilascio.
--
-- Il codice è la chiave stabile e non cambia mai: le ricorrenze lo conservano,
-- quindi rinominarlo orfanerebbe ogni riga che lo nomina. L'etichetta è testo
-- mostrato e si può correggere.
--
-- La riesecuzione aggiorna gruppo, colore e ordine, che appartengono al
-- prodotto, e non tocca etichetta e stato attivo, che appartengono a chi usa
-- l'applicazione: non deve cancellare una rinomina o una categoria messa da
-- parte.
--
-- I valori della riga in arrivo si nominano con VALUES() e non con l'alias di
-- riga: l'alias esiste solo su MySQL dalla 8.0.19, e su MariaDB è un errore di
-- sintassi.

INSERT INTO wf_categories (code, label, bucket, color, sort_order, active) VALUES
  ('home',           'Casa',             'needs',   '#3B82F6',  1, 1),
  ('groceries',      'Spesa alimentare', 'needs',   '#10B981',  2, 1),
  ('health',         'Salute',           'needs',   '#EF4444',  3, 1),
  ('transport',      'Auto e trasporti', 'needs',   '#F59E0B',  4, 1),
  ('insurance',      'Assicurazioni',    'needs',   '#059669',  5, 1),
  ('taxes',          'Tasse e tributi',  'needs',   '#64748B',  6, 1),
  ('debt',           'Debiti e rate',    'needs',   '#B91C1C',  7, 1),
  ('family',         'Famiglia e figli', 'needs',   '#F472B6',  8, 1),
  ('pets',           'Animali',          'needs',   '#D97706',  9, 1),
  ('personal',       'Cura personale',   'wants',   '#8B5CF6',  1, 1),
  ('leisure',        'Svago',            'wants',   '#EC4899',  2, 1),
  ('shopping',       'Shopping',         'wants',   '#D946EF',  3, 1),
  ('travel',         'Viaggi',           'wants',   '#0EA5E9',  4, 1),
  ('technology',     'Tecnologia',       'wants',   '#6366F1',  5, 1),
  ('education',      'Formazione',       'wants',   '#84CC16',  6, 1),
  ('other',          'Altro',            'wants',   '#9CA3AF', 99, 1),
  ('investments',    'Investimenti',     'savings', '#14B8A6',  1, 1),
  ('savings',        'Risparmi',         'savings', '#06B6D4',  2, 1),
  ('emergency_fund', 'Fondo emergenza',  'savings', '#EAB308',  3, 1),
  ('crypto',         'Criptovalute',     'savings', '#F97316',  4, 1)
ON DUPLICATE KEY UPDATE
  bucket     = VALUES(bucket),
  color      = VALUES(color),
  sort_order = VALUES(sort_order);
