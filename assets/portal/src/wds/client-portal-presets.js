/* Extracted from Well Done Suite Client Portal.html — sector presets for the Console configurator. */

export const MONO = "'JetBrains Mono', ui-monospace, monospace";

export const SANS = "'Onest', system-ui, sans-serif";

export const ICON = {
  home: 'M4 11l8-7 8 7v9H4z',
  box: 'M3 8l9-4 9 4v8l-9 4-9-4z M3 8l9 4 9-4 M12 12v8',
  quote: 'M6 3h12v18l-3-2-3 2-3-2-3 2z M9 8h6 M9 12h6',
  invoice: 'M5 3h14v18H5z M8 8h8 M8 12h8 M8 16h5',
  support: 'M12 3a9 9 0 100 18 9 9 0 000-18z M12 16.5v.01 M12 8.5v4',
  doc: 'M7 3h7l4 4v14H7z M14 3v4h4 M10 13h6 M10 17h4',
  cal: 'M4 6h16v15H4z M4 10h16 M9 3v4 M15 3v4',
  chat: 'M4 5h16v11H9l-5 4z M8 10h8',
  truck: 'M2 7h11v9H2z M13 11h5l3 3v2h-8z M6.5 19a1.6 1.6 0 100-3.2 1.6 1.6 0 000 3.2 M17.5 19a1.6 1.6 0 100-3.2 1.6 1.6 0 000 3.2',
  history: 'M12 7.5v5l4 2 M20.5 12a8.5 8.5 0 11-2.9-6.4 M21 4v4h-4',
  form: 'M5 4h14v16H5z M9 9h6 M9 13h6 M9 17h3',
  stream: 'M4 6h16 M4 12h16 M4 18h10',
  contact: 'M12 11a3.4 3.4 0 100-6.8 3.4 3.4 0 000 6.8 M5 20c0-3.6 3.1-5.6 7-5.6s7 2 7 5.6'
};

export const MODS = {
  orders: { icon: ICON.box, label: 'Orders' },
  quotes: { icon: ICON.quote, label: 'Quotes' },
  invoices: { icon: ICON.invoice, label: 'Invoices' },
  deliveries: { icon: ICON.truck, label: 'Deliveries' },
  tickets: { icon: ICON.support, label: 'Support' },
  bookings: { icon: ICON.cal, label: 'Bookings' },
  documents: { icon: ICON.doc, label: 'Documents' },
  messages: { icon: ICON.chat, label: 'Messages' },
  loyalty: { icon: ICON.history, label: 'History' },
  forms: { icon: ICON.form, label: 'Forms & consents' }
};

export const SECTORS = {
  Garage: {
    client: 'Nord Motor Works', initial: 'N', accent: '#B4451F', mode: 'dark',
    disp: "'Archivo', system-ui, sans-serif", host: 'my.nordmotorworks.co.uk',
    user: 'Hannah Reeve', userInitials: 'HR', account: 'CU-20418',
    legal: 'Nord Motor Works Ltd · VAT GB 418 2299 04',
    contact: { name: 'Marek Zielinski', role: 'Service advisor', sla: '2 working hours', phone: '020 7946 0412', tel: 'tel:+442079460412' },
    mods: ['orders', 'quotes', 'bookings', 'invoices', 'documents', 'messages', 'tickets', 'forms'],
    off: ['deliveries', 'loyalty'],
    homeCards: ['bookings'],
    modLabels: { orders: 'Repairs' },
    counts: { quotes: 1, invoices: 1, messages: 2 },
    states: ['Booked in', 'On the ramp', 'Parts on order', 'Road test', 'Ready for collection'],
    stepTimes: ['Mon 08:10', 'Mon 09:35', '11:20 BST', '—', '—'],
    stepNotes: ['Keys taken at reception', 'Ramp 3, Adam Sowa working on it', 'Rear discs due 14:00 from Hemel', 'Booked once parts are on', 'We call you before you travel'],
    step: 2,
    hero: {
      eyebrow: 'Your repair', ref: 'JOB-4471', title: '2019 Volvo V60 D4 · KX21 HRT',
      sub: 'Brake judder at speed, plus the annual service. Booked in Monday 08:00.',
      lines: {
        grid: 'minmax(0,2fr) 62px 90px 96px',
        cols: [{ label: 'Work' }, { label: 'Qty', align: 'right' }, { label: 'Price', align: 'right' }, { label: 'State', align: 'right' }],
        rows: [
          ['Annual service, oil and filters', '1', '£184.00', 'Done'],
          ['Rear discs and pads', '1', '£248.00', 'Waiting on you'],
          ['Road test after brake work', '1', '£0.00', 'Booked']
        ]
      },
      actions: [['Authorise £248.00', 1], ['Ask a question', 0]],
      foot: 'Nothing is fitted until you authorise it in writing.'
    },
    side: {
      eyebrow: 'Needs you', title: 'Rear discs — £248.00 to authorise', sub: 'Measured at 1.4 mm below minimum. Photos attached to the quote.', rail: 'warn', cta: 'Review and authorise',
      list: [['Photo of nearside disc', '2.1 MB'], ['Quote QUO-1180', '£248.00'], ['Courtesy car held', 'until 17:00']]
    },
    stream: [
      ['11:20 BST', 'Today', 'Quote', 'warn', 'Rear discs and pads — £248.00 to authorise', 'Marek Zielinski · QUO-1180 · photos attached', 'Authorise'],
      ['09:35 BST', 'Today', 'Repair', 'ok', 'On the ramp — ramp 3', 'Adam Sowa started the service at 09:35', ''],
      ['08:12 BST', 'Today', 'Message', 'plain', '“Keys received, we will call before anything is fitted.”', 'Marek Zielinski · reception', 'Reply'],
      ['16:40 BST', 'Mon 2 Sep', 'Invoice', 'ok', 'INV-9042 paid — £96.00', 'Diagnostic charge · card ending 4417', ''],
      ['15:02 BST', 'Mon 2 Sep', 'Document', 'plain', 'MOT certificate 2025 added', 'PDF · 214 KB · expires 14 Aug 2026', 'Open'],
      ['09:00 BST', 'Fri 30 Aug', 'Booking', 'plain', 'Service booked for Mon 2 Sep, 08:00', 'Courtesy car reserved', '']
    ]
  },
  Restaurant: {
    client: 'Osteria Nord', initial: 'O', accent: '#8A2B1C', mode: 'light',
    disp: "'Instrument Serif', Georgia, serif", host: 'guests.osterianord.pl',
    user: 'Piotr Lewandowski', userInitials: 'PL', account: 'GU-3391',
    legal: 'Osteria Nord Sp. z o.o. · NIP 5252 771 004',
    contact: { name: 'Klara Nowak', role: 'Front of house', sla: '30 minutes', phone: '022 512 8840', tel: 'tel:+48225128840' },
    mods: ['orders', 'bookings', 'loyalty', 'invoices', 'messages', 'documents', 'forms'],
    off: ['quotes', 'tickets', 'deliveries'],
    homeCards: ['loyalty', 'bookings'],
    modLabels: { orders: 'Orders', bookings: 'Tables', loyalty: 'Visits' },
    counts: { messages: 1 },
    states: ['Received', 'In the kitchen', 'On the pass', 'Served'],
    stepTimes: ['19:41 CEST', '19:44 CEST', '—', '—'],
    stepNotes: ['Table 12, four covers', 'Pass called by Chef Ruta', 'Two minutes on the sea bass', 'Enjoy your evening'],
    step: 1,
    hero: {
      eyebrow: 'Tonight', ref: 'ORD-2210', title: 'Table 12 · four covers',
      sub: 'Ordered at 19:41. One allergy on file: shellfish, seat 3.',
      lines: {
        grid: 'minmax(0,2fr) 62px 90px 96px',
        cols: [{ label: 'Dish' }, { label: 'Qty', align: 'right' }, { label: 'Price', align: 'right' }, { label: 'State', align: 'right' }],
        rows: [
          ['Burrata, broad beans, mint', '2', '68,00 zł', 'Served'],
          ['Sea bass, brown butter', '2', '156,00 zł', 'In the kitchen'],
          ['Vermentino, glass', '4', '96,00 zł', 'Served']
        ]
      },
      actions: [['Add to the order', 1], ['Call the table over', 0]],
      foot: 'Allergy notes travel with the ticket to the kitchen screen.'
    },
    side: {
      eyebrow: 'Your table', title: 'Sat 14 Sep, 19:30', sub: 'Four covers, window if it is free. Held for 15 minutes.', rail: 'accent',
      stats: [['Visits this year', '11'], ['Usual table', '12'], ['On file', 'Shellfish'], ['Deposit', '0,00 zł']], cta: 'Change the booking'
    },
    stream: [
      ['19:44 CEST', 'Today', 'Order', 'ok', 'Sea bass is in the kitchen', 'Chef Ruta · two minutes behind the starters', ''],
      ['19:41 CEST', 'Today', 'Order', 'plain', 'Order placed at table 12 — 320,00 zł', 'Four covers · allergy noted on seat 3', 'Open'],
      ['12:05 CEST', 'Today', 'Message', 'plain', '“We kept the window table for Saturday.”', 'Klara Nowak · front of house', 'Reply'],
      ['21:50 CEST', 'Sat 31 Aug', 'Receipt', 'ok', 'Paid 412,00 zł — card', 'Receipt sent to piotr@…  · tip 10%', 'Open'],
      ['19:30 CEST', 'Sat 31 Aug', 'Visit', 'plain', 'Eleventh visit this year', 'Two on the tasting menu · no allergy incidents', ''],
      ['10:12 CEST', 'Tue 27 Aug', 'Consent', 'plain', 'Marketing e-mail consent updated', 'Menu changes only, no offers', 'Open']
    ]
  },
  Shop: {
    client: 'Harrow & Field', initial: 'H', accent: '#0E5C4A', mode: 'light',
    disp: SANS, host: 'account.harrowandfield.com',
    user: 'Ada Whitlock', userInitials: 'AW', account: 'CU-88213',
    legal: 'Harrow & Field Ltd · company 09912844',
    contact: { name: 'Sam Oduya', role: 'Customer care', sla: '4 working hours', phone: '0161 496 0022', tel: 'tel:+441614960022' },
    mods: ['orders', 'deliveries', 'invoices', 'loyalty', 'tickets', 'messages', 'documents', 'forms'],
    off: ['quotes', 'bookings'],
    homeCards: ['loyalty', 'tickets'],
    modLabels: { loyalty: 'Purchase history' },
    counts: { tickets: 1, deliveries: 1 },
    states: ['Paid', 'Packed', 'With courier', 'Out for delivery', 'Delivered'],
    stepTimes: ['Tue 14:02', 'Wed 08:30', 'Wed 17:45', 'Today 07:10', '—'],
    stepNotes: ['Card ending 8821', 'Packed by Iwona K.', 'DPD scanned it at Warrington', 'Driver Kevin · stop 14 of 62', 'Signature not required'],
    step: 3,
    hero: {
      eyebrow: 'Your order', ref: 'ORD-77140', title: 'Out for delivery — today, 13:40–14:40',
      sub: 'Three items, one parcel. DPD, tracking 8842 1190 3345.',
      lines: {
        grid: 'minmax(0,2fr) 96px 78px 96px',
        cols: [{ label: 'Item' }, { label: 'SKU', align: 'right' }, { label: 'Qty', align: 'right' }, { label: 'Price', align: 'right' }],
        rows: [
          ['Waxed cotton field coat, olive', 'HF-2201', '1', '£238.00'],
          ['Lambswool crew, oat', 'HF-4417', '2', '£178.00'],
          ['Leather belt, 34"', 'HF-0910', '1', '£64.00']
        ]
      },
      actions: [['Track the parcel', 1], ['Change the delivery day', 0]],
      foot: 'Returns are free for 30 days from delivery.'
    },
    side: {
      eyebrow: 'Delivery', title: 'DPD · stop 14 of 62', sub: 'Kevin is driving. The window narrows as he gets closer.', rail: 'ok',
      meter: { value: '14', of: '/ 62', pct: '23%', label: 'Stops completed on this route' },
      list: [['Left the depot', '07:10'], ['Window', '13:40–14:40'], ['Safe place', 'Porch']]
    },
    stream: [
      ['07:10 BST', 'Today', 'Delivery', 'ok', 'Out for delivery — window 13:40–14:40', 'DPD · 8842 1190 3345 · driver Kevin', 'Track'],
      ['16:20 BST', 'Wed 4 Sep', 'Support', 'warn', 'Return started for the oat crew, size M', 'Ticket #C-2214 · label e-mailed, drop by Sunday', 'Open'],
      ['08:30 BST', 'Wed 4 Sep', 'Order', 'ok', 'Packed and labelled', 'One parcel, 2.4 kg', ''],
      ['14:02 BST', 'Tue 3 Sep', 'Payment', 'ok', 'Paid £480.00 — card ending 8821', 'Invoice INV-77140 · VAT receipt attached', 'Open'],
      ['11:41 BST', 'Tue 3 Sep', 'Order', 'plain', 'Order placed — three items', 'Delivery to 14 Peel Street, M4', 'Open'],
      ['09:15 BST', 'Fri 30 Aug', 'History', 'plain', 'Ninth order this year', 'Lifetime spend £3,140.00', '']
    ]
  },
  Distribution: {
    client: 'Baltic Freight Co.', initial: 'B', accent: '#16457A', mode: 'light',
    disp: "'IBM Plex Sans', system-ui, sans-serif", host: 'portal.balticfreight.eu',
    user: 'Tomas Berg', userInitials: 'TB', account: 'AC-1042',
    legal: 'Baltic Freight Co. AB · org. 556914-2201',
    contact: { name: 'Eva Lind', role: 'Account desk', sla: '1 working hour', phone: '+46 8 550 121 40', tel: 'tel:+4685501214' },
    mods: ['deliveries', 'orders', 'invoices', 'documents', 'tickets', 'quotes', 'messages', 'forms'],
    off: ['bookings', 'loyalty'],
    homeCards: ['invoices', 'documents'],
    modLabels: { orders: 'Consignments', deliveries: 'In transit' },
    counts: { invoices: 2, documents: 1, tickets: 1 },
    states: ['Booked', 'Loaded', 'In transit', 'At depot', 'Delivered'],
    stepTimes: ['Mon 06:00', 'Mon 11:20', 'Tue 04:15', '—', '—'],
    stepNotes: ['Slot confirmed at Gdynia', '18 pallets, 12.4 t', 'Crossing Rødby–Puttgarden', 'Malmö depot, ETA 06:40', 'Signed POD lands here'],
    step: 2,
    hero: {
      eyebrow: 'Live consignment', ref: 'CON-30188', title: 'Gdynia → Malmö · 18 pallets',
      sub: 'Trailer SE-8841. ETA Malmö depot Wed 06:40 CEST, unchanged since booking.',
      lines: {
        grid: 'minmax(0,1.6fr) 96px 84px 110px',
        cols: [{ label: 'Consignment' }, { label: 'Pallets', align: 'right' }, { label: 'Weight', align: 'right' }, { label: 'ETA', align: 'right' }],
        rows: [
          ['CON-30188 · Gdynia → Malmö', '18', '12.4 t', 'Wed 06:40'],
          ['CON-30171 · Gdynia → Aarhus', '6', '4.1 t', 'Thu 11:00'],
          ['CON-30140 · Riga → Gdynia', '24', '17.8 t', 'Delivered']
        ]
      },
      actions: [['Download CMR', 1], ['Flag a discrepancy', 0]],
      foot: 'Temperature log and CMR attach to the consignment automatically.'
    },
    side: {
      eyebrow: 'This month', title: '42 consignments moved', sub: 'Against a contracted 40. Overage bills at the framework rate.', rail: 'accent',
      stats: [['Consignments', '42'], ['On time', '97%'], ['Pallets', '684'], ['Claims', '1']],
      list: [['Invoice INV-4412 overdue', '4 days'], ['Damage claim CLM-88', 'open']]
    },
    stream: [
      ['04:15 CEST', 'Today', 'Transit', 'ok', 'CON-30188 crossed Rødby–Puttgarden', 'On plan · ETA Malmö Wed 06:40', 'Track'],
      ['17:02 CEST', 'Tue 3 Sep', 'Invoice', 'bad', 'INV-4412 overdue — 18,420.00 SEK', '4 days past terms · net 30', 'Pay now'],
      ['11:20 CEST', 'Mon 2 Sep', 'Consignment', 'plain', 'CON-30188 loaded at Gdynia — 18 pallets', 'Trailer SE-8841 · seal 449120', 'Open'],
      ['09:44 CEST', 'Mon 2 Sep', 'Document', 'warn', 'CMR for CON-30171 needs your signature', 'PDF · 118 KB · Eva Lind requested it', 'Sign'],
      ['15:30 CEST', 'Fri 30 Aug', 'Claim', 'warn', 'CLM-88 — two cases damaged on CON-30140', 'Photos filed at Riga · assessor assigned', 'Open'],
      ['08:00 CEST', 'Fri 30 Aug', 'Quote', 'plain', 'Q4 framework rate quoted', 'QUO-2210 · valid to 30 Sep', 'Open']
    ]
  },
  Agency: {
    client: 'Nine Yards Studio', initial: 'N', accent: '#C4342B', mode: 'dark',
    disp: "'Space Grotesk', system-ui, sans-serif", host: 'clients.nineyards.studio',
    user: 'Dana Ruiz', userInitials: 'DR', account: 'CL-0074',
    legal: 'Nine Yards Studio Ltd · company 11209844',
    contact: { name: 'Owen Pratt', role: 'Account director', sla: '3 working hours', phone: '020 3475 1180', tel: 'tel:+442034751180' },
    mods: ['orders', 'quotes', 'invoices', 'documents', 'messages', 'tickets', 'bookings', 'forms'],
    off: ['deliveries', 'loyalty'],
    homeCards: ['invoices', 'messages'],
    modLabels: { orders: 'Briefs', quotes: 'Estimates', bookings: 'Sessions' },
    counts: { orders: 2, quotes: 1, invoices: 1 },
    states: ['Brief', 'In production', 'Your review', 'Approved', 'Live'],
    stepTimes: ['12 Aug', '19 Aug', 'Today 09:10', '—', '—'],
    stepNotes: ['Scope signed at 34 days', 'Design and build in LAB', 'Two items waiting on you', 'Both approvers must sign', 'Release goes out Friday 17:00'],
    step: 2,
    hero: {
      eyebrow: 'Waiting on you', ref: 'BRF-0212', title: 'Autumn campaign — two items to approve',
      sub: 'Approve both and Friday’s release holds. Anything unapproved by Thursday 17:00 moves to the next slot.',
      lines: {
        grid: 'minmax(0,2fr) 110px 86px 96px',
        cols: [{ label: 'Item' }, { label: 'Ref', align: 'right' }, { label: 'Round', align: 'right' }, { label: 'State', align: 'right' }],
        rows: [
          ['Homepage hero, copy and art', 'ITM-4410', '2', 'Your review'],
          ['Email one of three', 'ITM-4411', '1', 'Your review'],
          ['Paid social cutdowns', 'ITM-4402', '3', 'Approved']
        ]
      },
      actions: [['Approve both items', 1], ['Leave a comment', 0]],
      foot: 'Approvals are logged with your name and the time — that log is the audit trail.'
    },
    side: {
      eyebrow: 'Retainer', title: 'September · 34 days', sub: 'Used 21.5 days. Overage is quoted before it is worked.', rail: 'accent',
      meter: { value: '21.5', of: '/ 34 d', pct: '63%', label: 'Days used this month' },
      list: [['Design', '11.0 d'], ['Build', '8.5 d'], ['Account', '2.0 d']]
    },
    stream: [
      ['09:10 BST', 'Today', 'Approval', 'warn', 'Two items are waiting on your approval', 'Owen Pratt · needed by Thu 17:00 for Friday’s release', 'Review'],
      ['08:02 BST', 'Today', 'Message', 'plain', '“Copy is trimmed to the 42-character limit.”', 'Ines Vogel · copywriter · on ITM-4410', 'Reply'],
      ['18:20 BST', 'Wed 4 Sep', 'Invoice', 'warn', 'INV-2208 due Friday — £6,400.00', 'September retainer · net 14', 'Pay now'],
      ['14:15 BST', 'Wed 4 Sep', 'Item', 'ok', 'Paid social cutdowns approved', 'Approved by you at 14:15 · round 3', ''],
      ['10:40 BST', 'Tue 3 Sep', 'Estimate', 'plain', 'QUO-1440 — additional 4 days for the microsite', 'Valid to 17 Sep · not started until you accept', 'Open'],
      ['16:00 BST', 'Mon 19 Aug', 'Document', 'plain', 'Scope of work, signed', 'PDF · 340 KB · both signatures', 'Open']
    ]
  },
  Freelancer: {
    client: 'Wolska Studio', initial: 'W', accent: '#4B3F8F', mode: 'light',
    disp: SANS, host: 'clients.wolska.studio',
    user: 'Michal Grabowski', userInitials: 'MG', account: 'CL-018',
    legal: 'Anna Wolska · sole trader · NIP 7010 442 118',
    contact: { name: 'Anna Wolska', role: 'The person doing the work', sla: 'one working day', phone: '+48 601 220 118', tel: 'tel:+48601220118' },
    mods: ['orders', 'quotes', 'invoices', 'documents', 'messages', 'forms', 'bookings'],
    off: ['tickets', 'deliveries', 'loyalty'],
    homeCards: ['invoices'],
    modLabels: { orders: 'Projects', bookings: 'Calls' },
    counts: { quotes: 1, invoices: 1 },
    states: ['Scoped', 'In progress', 'Your review', 'Delivered', 'Invoiced'],
    stepTimes: ['12 Aug', '21 Aug', '—', '—', '—'],
    stepNotes: ['Two-stage scope, deposit paid', 'Milestone 2 of 4 in hand', 'You get three working days to read it', 'Files and source handed over', 'Final 50% on delivery'],
    step: 1,
    hero: {
      eyebrow: 'Your project', ref: 'PRJ-018', title: 'Brand refresh · milestone 2 of 4',
      sub: 'Wordmark and colour are done. Type system lands Friday, then it comes to you to read.',
      lines: {
        grid: 'minmax(0,2fr) 110px 96px 100px',
        cols: [{ label: 'Milestone' }, { label: 'Due', align: 'right' }, { label: 'Fee', align: 'right' }, { label: 'State', align: 'right' }],
        rows: [
          ['1 · Audit and direction', '19 Aug', '4,000 zł', 'Delivered'],
          ['2 · Wordmark and colour', '6 Sep', '6,000 zł', 'In progress'],
          ['3 · Type and layout system', '20 Sep', '6,000 zł', 'Scoped']
        ]
      },
      actions: [['Open the current files', 1], ['Ask Anna something', 0]],
      foot: 'Everything sent stays here — nothing important happens in e-mail.'
    },
    side: {
      eyebrow: 'Money', title: 'Deposit paid · 50% on delivery', sub: 'Invoice 2 of 3 issued when milestone 2 is signed off.', rail: 'accent',
      stats: [['Project fee', '20,000 zł'], ['Paid', '4,000 zł'], ['Next due', '6,000 zł'], ['Terms', 'net 7']],
      list: [['INV-018/2 draft', '6,000 zł'], ['Call, Fri 11:00', '30 min']]
    },
    stream: [
      ['10:05 CEST', 'Today', 'Project', 'ok', 'Milestone 2 · wordmark set, colour ramps built', 'Anna Wolska · files land Friday for your read', 'Open'],
      ['09:12 CEST', 'Today', 'Message', 'plain', '“Two directions for the type system — I lean toward the second.”', 'Anna Wolska · on PRJ-018', 'Reply'],
      ['17:40 CEST', 'Tue 3 Sep', 'Quote', 'warn', 'QUO-018/2 — social templates, 3,200 zł', 'Optional add-on · nothing starts until you accept', 'Open'],
      ['12:00 CEST', 'Mon 2 Sep', 'Invoice', 'ok', 'INV-018/1 paid — 4,000 zł', 'Deposit · transfer received', 'Open'],
      ['15:20 CEST', 'Mon 19 Aug', 'Delivery', 'ok', 'Milestone 1 delivered and signed off', 'Audit PDF · 4.2 MB · direction chosen: B', 'Open'],
      ['11:00 CEST', 'Mon 12 Aug', 'Document', 'plain', 'Agreement signed', 'Two-stage scope · 20,000 zł · net 7', 'Open']
    ]
  },
  Services: {
    client: 'Meridian Facilities', initial: 'M', accent: '#0F6B8A', mode: 'light',
    disp: SANS, host: 'portal.meridianfm.co.uk',
    user: 'Grace Adeyemi', userInitials: 'GA', account: 'SI-4120',
    legal: 'Meridian Facilities Ltd · company 07721904',
    contact: { name: 'Dermot Kelly', role: 'Site manager', sla: '1 working hour', phone: '0121 496 7710', tel: 'tel:+441214967710' },
    mods: ['orders', 'bookings', 'quotes', 'invoices', 'tickets', 'documents', 'messages', 'forms'],
    off: ['deliveries', 'loyalty'],
    homeCards: ['tickets'],
    modLabels: { orders: 'Work orders', bookings: 'Visits', tickets: 'Reports' },
    counts: { orders: 1, quotes: 1, tickets: 2 },
    states: ['Reported', 'Scheduled', 'Engineer on site', 'Fixed', 'Signed off'],
    stepTimes: ['Mon 07:40', 'Mon 08:05', '09:20 BST', '—', '—'],
    stepNotes: ['Reported by your night porter', 'Two engineers assigned, 4h window', 'Aled Pryce is in the boiler room', 'Pressure test before we leave', 'You sign it off on this screen'],
    step: 2,
    hero: {
      eyebrow: 'Live work order', ref: 'WO-8841', title: 'Boiler room · no hot water, floors 3–5',
      sub: 'Reported 07:40, response promised within 4 hours. On site since 09:20.',
      lines: {
        cols: [{ label: 'Work' }, { label: 'Qty', align: 'right' }, { label: 'Cost', align: 'right' }, { label: 'State', align: 'right' }],
        rows: [
          ['Pump replacement, primary circuit', '1', '£640.00', 'In progress'],
          ['Expansion vessel recharge', '1', '£85.00', 'Done'],
          ['Legionella flush, floors 3–5', '1', '£210.00', 'Waiting on you']
        ]
      },
      actions: [['Approve the flush — £210.00', 1], ['Message the site manager', 0]],
      foot: 'Out-of-hours labour is quoted before it is worked, never after.'
    },
    side: {
      eyebrow: 'On site now', title: 'Aled Pryce · engineer', sub: 'Arrived 09:20. Expects to be clear by 13:00.', rail: 'ok',
      list: [['Response promised', '4h'], ['Time on site', '1h 40m'], ['Second engineer', 'from 11:00']], cta: 'See today’s visit'
    },
    stream: [
      ['09:20 BST', 'Today', 'Visit', 'ok', 'Aled Pryce arrived on site', 'Boiler room, floors 3–5 · WO-8841', ''],
      ['08:52 BST', 'Today', 'Quote', 'warn', 'Legionella flush — £210.00 to approve', 'Dermot Kelly · needed before the system refills', 'Approve'],
      ['08:05 BST', 'Today', 'Work order', 'plain', 'WO-8841 scheduled — 4 hour response', 'Two engineers assigned', 'Open'],
      ['07:40 BST', 'Today', 'Report', 'warn', 'No hot water reported, floors 3–5', 'Night porter · logged against Meridian House', 'Open'],
      ['16:10 BST', 'Tue 3 Sep', 'Report', 'plain', 'Lift 2 door sensor — cleared', 'REP-4402 · closed same day', ''],
      ['09:00 BST', 'Mon 2 Sep', 'Document', 'plain', 'Planned maintenance schedule, Q4', 'PDF · 264 KB · 42 visits planned', 'Open']
    ]
  },
  Events: {
    client: 'Northlight Events', initial: 'N', accent: '#6D3FA6', mode: 'dark',
    disp: "'Space Grotesk', system-ui, sans-serif", host: 'my.northlight.events',
    user: 'Sofia Marek', userInitials: 'SM', account: 'EV-0221',
    legal: 'Northlight Events Ltd · company 12440188',
    contact: { name: 'Ruth Iversen', role: 'Event producer', sla: '2 working hours', phone: '020 3960 4410', tel: 'tel:+442039604410' },
    mods: ['bookings', 'orders', 'quotes', 'invoices', 'documents', 'messages', 'forms'],
    off: ['deliveries', 'tickets', 'loyalty'],
    homeCards: ['invoices', 'documents'],
    modLabels: { bookings: 'Event dates', orders: 'Your event', quotes: 'Proposals' },
    counts: { orders: 1, documents: 1, invoices: 1 },
    states: ['Date held', 'Deposit paid', 'Run sheet', 'Final numbers', 'Delivered'],
    stepTimes: ['12 Jun', '19 Jun', 'Today 11:05', 'Due 31 Oct', '14 Nov'],
    stepNotes: ['Held for 14 days without charge', '25% · £4,200.00 received', 'Draft is with you to read', 'Numbers lock 14 days out', 'Doors at 19:00'],
    step: 2,
    hero: {
      eyebrow: 'Your event', ref: 'EVT-2210', title: 'Company dinner · 180 guests · Fri 14 Nov',
      sub: 'Great Hall from 17:00, doors 19:00. Run sheet draft is with you to read.',
      lines: {
        cols: [{ label: 'Line' }, { label: 'Qty', align: 'right' }, { label: 'Price', align: 'right' }, { label: 'State' }],
        rows: [
          ['Great Hall, exclusive use', '1', '£6,800.00', 'Confirmed'],
          ['Three-course dinner, per head', '180', '£9,900.00', 'Menu to choose'],
          ['Stage, sound and lighting', '1', '£2,100.00', 'Confirmed']
        ]
      },
      actions: [['Read the run sheet', 1], ['Choose the menu', 0]],
      foot: 'Final numbers lock 14 days before. Below 160 the per-head rate changes.'
    },
    side: {
      eyebrow: 'Counting down', title: '69 days to doors', sub: 'Two things are still with you: the menu and the run sheet.', rail: 'accent',
      stats: [['Guests', '180'], ['Confirmed', '142'], ['Deposit paid', '£4,200'], ['Balance due', '31 Oct']], cta: 'Open the guest list'
    },
    stream: [
      ['11:05 GMT', 'Today', 'Run sheet', 'warn', 'Run sheet draft is ready to read', 'Ruth Iversen · comments by Fri please', 'Read'],
      ['10:20 GMT', 'Today', 'Guest list', 'plain', '142 of 180 guests confirmed', 'Dietary notes on 9 · 3 accessible seats', 'Open'],
      ['17:40 GMT', 'Wed 4 Sep', 'Invoice', 'warn', 'Balance £14,600.00 due 31 Oct', 'INV-2210/2 · net 30 from today', 'Pay now'],
      ['12:00 GMT', 'Tue 3 Sep', 'Document', 'warn', 'Licensed premises rules need signing', 'PDF · 88 KB · required before doors', 'Sign'],
      ['09:15 GMT', 'Thu 19 Jun', 'Deposit', 'ok', 'Deposit £4,200.00 received', '25% · date confirmed for 14 Nov', ''],
      ['14:30 GMT', 'Wed 12 Jun', 'Proposal', 'ok', 'Proposal accepted — £18,800.00', 'QUO-2210 · 180 guests, Great Hall', 'Open']
    ]
  },
  Professional: {
    client: 'Kessler & Vogt', initial: 'K', accent: '#8A6A1F', mode: 'light',
    disp: "'IBM Plex Sans', system-ui, sans-serif", host: 'clients.kesslervogt.com',
    user: 'Ola Brandt', userInitials: 'OB', account: 'CL-2044',
    legal: 'Kessler & Vogt LLP · registered auditors, OC402118',
    contact: { name: 'Ingrid Vogt', role: 'Engagement partner', sla: 'one working day', phone: '020 7188 4400', tel: 'tel:+442071884400' },
    mods: ['orders', 'documents', 'quotes', 'invoices', 'bookings', 'messages', 'forms'],
    off: ['deliveries', 'tickets', 'loyalty'],
    homeCards: ['documents'],
    modLabels: { orders: 'Matters', quotes: 'Engagements', bookings: 'Meetings' },
    counts: { orders: 1, documents: 2 },
    states: ['Engaged', 'Information gathering', 'Drafting', 'Your review', 'Filed'],
    stepTimes: ['14 Apr', '2 Jul', '28 Aug', '—', 'Due 31 Dec'],
    stepNotes: ['Engagement letter signed', 'Six of seven items received', 'Draft accounts prepared', 'Directors read and approve', 'Filed at Companies House'],
    step: 2,
    hero: {
      eyebrow: 'Live matter', ref: 'MAT-2044', title: 'Statutory accounts, year to 31 March',
      sub: 'Drafting. One item is still outstanding: the year-end stock count sheet.',
      lines: {
        cols: [{ label: 'Deliverable' }, { label: 'Ref', align: 'right' }, { label: 'Due', align: 'right' }, { label: 'State', align: 'right' }],
        rows: [
          ['Statutory accounts', 'MAT-2044', '31 Dec', 'Drafting'],
          ['Corporation tax return CT600', 'MAT-2045', '31 Dec', 'Waiting on accounts'],
          ['Stock count sheet, year end', 'REQ-118', '12 Sep', 'Waiting on you']
        ]
      },
      actions: [['Upload the stock count', 1], ['Ask Ingrid a question', 0]],
      foot: 'Everything you send is held under engagement terms and logged with a timestamp.'
    },
    side: {
      eyebrow: 'Deadlines', title: 'Filing due 31 December', sub: 'Late filing is a £150 penalty from day one. We file 14 days early by default.', rail: 'warn',
      list: [['Stock count sheet', 'due 12 Sep'], ['Draft to directors', '3 Oct'], ['Filing', '17 Dec']], cta: 'Send the missing item'
    },
    stream: [
      ['09:30 BST', 'Today', 'Request', 'warn', 'Stock count sheet still outstanding', 'Ingrid Vogt · REQ-118 · due 12 Sep', 'Upload'],
      ['16:20 BST', 'Wed 28 Aug', 'Matter', 'plain', 'Draft accounts prepared', 'Awaiting the last item before your review', 'Open'],
      ['11:00 BST', 'Tue 20 Aug', 'Document', 'warn', 'Directors’ representation letter to sign', 'PDF · 96 KB · both directors', 'Sign'],
      ['10:05 BST', 'Fri 2 Aug', 'Invoice', 'ok', 'INV-4402 paid — £2,400.00', 'Quarterly fee · net 14', ''],
      ['15:40 BST', 'Tue 2 Jul', 'Matter', 'plain', 'Six of seven year-end items received', 'Bank statements, ledgers, payroll', 'Open'],
      ['12:00 BST', 'Mon 14 Apr', 'Engagement', 'ok', 'Engagement letter signed', 'Accounts, CT600 and payroll · fixed fee', 'Open']
    ]
  },
  Mixed: {
    client: 'Whitfield Group', initial: 'W', accent: '#0B6E4F', mode: 'light',
    disp: SANS, host: 'account.whitfieldgroup.co.uk',
    user: 'Ben Okonjo', userInitials: 'BO', account: 'CU-1001',
    legal: 'Whitfield Group Ltd · workshop, shop and events · company 06621488',
    contact: { name: 'Priya Raman', role: 'Group account manager', sla: '2 working hours', phone: '0113 496 2200', tel: 'tel:+441134962200' },
    lines: [['Workshop', 'Garage'], ['Shop', 'Shop'], ['Events', 'Events']],
    mods: ['orders', 'bookings', 'deliveries', 'quotes', 'invoices', 'documents', 'messages', 'tickets', 'loyalty', 'forms'],
    off: [],
    homeCards: ['invoices', 'deliveries'],
    modLabels: { orders: 'Jobs & orders', bookings: 'Bookings' },
    counts: { orders: 2, quotes: 2, invoices: 2, deliveries: 1, tickets: 1, documents: 1 },
    states: ['Received', 'In hand', 'With you', 'Done'],
    stepTimes: ['—', '—', '—', '—'],
    stepNotes: ['', '', '', ''],
    step: 1,
    hero: { eyebrow: '', ref: '', title: '', sub: '', lines: { cols: [{ label: '' }, { label: '' }, { label: '' }, { label: '' }], rows: [] }, actions: [], foot: '' },
    side: { eyebrow: '', title: '', sub: '', rail: 'accent' },
    stream: []
  }
};

/* Per-sector module records. Each row: [ref/when, what, value, state, tone] */

export const ROWS = {
  Garage: {
    orders: [['JOB-4471', '2019 Volvo V60 D4 · KX21 HRT', '£528.00', 'Parts on order', 'warn'], ['JOB-4402', 'Tyres, pair, fitted', '£318.00', 'Completed', 'ok'], ['JOB-4361', 'Annual service', '£280.00', 'Completed', 'ok']],
    quotes: [['QUO-1180', 'Rear discs and pads, both sides', '£248.00', 'Waiting on you', 'warn'], ['QUO-1174', 'Annual service, parts and labour', '£184.00', 'Accepted', 'ok'], ['QUO-1160', 'Cambelt and water pump', '£612.00', 'Expired 30 Aug', 'plain']],
    invoices: [['INV-9042', 'Diagnostic charge', '£96.00', 'Paid 2 Sep', 'ok'], ['INV-8990', 'Service and MOT', '£280.00', 'Due 12 Sep', 'warn'], ['INV-8871', 'Tyres, pair, fitted', '£318.00', 'Paid 14 Aug', 'ok']],
    bookings: [['Thu 12 Sep 09:30', 'Road test after brake work', '45m', 'Confirmed', 'ok'], ['Mon 2 Sep 08:00', 'Service and brake work', '1 day', 'Attended', 'plain'], ['14 Aug 2026', 'MOT due', '1h', 'Reminder set', 'plain']],
    documents: [['DOC-2210', 'MOT certificate 2025', '214 KB', 'Valid to 14 Aug 26', 'ok'], ['DOC-2204', 'Service history, stamped', '1.1 MB', 'Issued', 'ok'], ['DOC-2190', 'Brake inspection photos', '2.1 MB', 'On QUO-1180', 'plain']],
    messages: [['Today 08:12', '“Keys received, nothing fitted yet.”', 'JOB-4471', 'Marek Zielinski'], ['Mon 16:40', '“Diagnostic done, quote to follow.”', 'JOB-4471', 'Marek Zielinski'], ['30 Aug 09:00', '“Courtesy car is reserved for Monday.”', 'Booking', 'Reception']],
    tickets: [['#G-1180', 'Courtesy car return time', '2h 10m', 'Marek Zielinski', 'warn'], ['#G-1142', 'Invoice address change', '—', 'Closed', 'ok'], ['#G-1101', 'Wheel alignment query', '—', 'Closed', 'ok']],
    forms: [['12 Aug 09:40', 'Repair authorisation terms', 'v3.0', 'Accepted', 'ok'], ['12 Aug 09:41', 'Courtesy car agreement', 'v1.2', 'Signed', 'ok'], ['—', 'Marketing e-mail', 'v2.0', 'Declined', 'plain']]
  },
  Restaurant: {
    orders: [['ORD-2210', 'Table 12 · four covers', '320,00 zł', 'In the kitchen', 'warn'], ['ORD-2188', 'Table 4 · two covers', '412,00 zł', 'Served', 'ok'], ['ORD-2140', 'Takeaway · three dishes', '188,00 zł', 'Collected', 'ok']],
    bookings: [['Sat 14 Sep 19:30', 'Table for four, window if free', '2h 00m', 'Confirmed', 'ok'], ['Fri 20 Sep 20:00', 'Tasting menu, six covers', '3h 00m', 'Waiting on deposit', 'warn'], ['Sat 31 Aug 19:30', 'Table for two', '2h 00m', 'Attended', 'plain']],
    loyalty: [['31 Aug', 'Dinner, four covers', '412,00 zł', 'Paid', 'ok'], ['17 Aug', 'Tasting menu, two', '560,00 zł', 'Paid', 'ok'], ['2 Aug', 'Lunch, two covers', '168,00 zł', 'Paid', 'ok']],
    invoices: [['FV-2210', 'Table 12 · 5 Sep', '320,00 zł', 'Paid', 'ok'], ['FV-2188', 'Table 4 · 31 Aug', '412,00 zł', 'Paid', 'ok'], ['FV-2101', 'Private room deposit', '400,00 zł', 'Refunded', 'plain']],
    messages: [['Today 12:05', '“We kept the window table for Saturday.”', 'Booking 14 Sep', 'Klara Nowak'], ['Fri 18:40', '“Sea bass is off tonight — hake instead?”', 'ORD-2188', 'Klara Nowak'], ['27 Aug 10:12', '“Allergy note added to your profile.”', 'Profile', 'Klara Nowak']],
    documents: [['DOC-880', 'Receipt · 31 Aug', '96 KB', 'Issued', 'ok'], ['DOC-861', 'Private room terms', '180 KB', 'Signed', 'ok'], ['DOC-844', 'Allergen list, September', '120 KB', 'Current', 'ok']],
    forms: [['27 Aug 10:12', 'Marketing e-mail — menu changes only', 'v2.1', 'Given', 'ok'], ['12 Aug 11:00', 'Terms of service', 'v4.0', 'Accepted', 'ok'], ['—', 'Photography on site', 'v1.0', 'Not asked', 'plain']]
  },
  Shop: {
    orders: [['ORD-77140', 'Field coat, crew ×2, belt', '£480.00', 'Out for delivery', 'ok'], ['ORD-76002', 'Lambswool scarf', '£78.00', 'Delivered', 'ok'], ['ORD-75411', 'Chore jacket, indigo', '£185.00', 'Returned', 'plain']],
    deliveries: [['8842 1190 3345', 'Warrington → Manchester M4', 'Today 14:40', 'Out for delivery', 'ok'], ['RET-2214', 'Manchester M4 → Warrington', 'Due Sunday', 'Label sent', 'warn'], ['8811 4402 1190', 'Warrington → Manchester M4', '12 Aug', 'Delivered', 'ok']],
    invoices: [['INV-77140', 'Order ORD-77140', '£480.00', 'Paid 3 Sep', 'ok'], ['INV-76002', 'Order ORD-76002', '£78.00', 'Paid 12 Aug', 'ok'], ['CRN-75411', 'Credit note · ORD-75411', '−£185.00', 'Refunded', 'plain']],
    loyalty: [['3 Sep', 'Field coat, crew ×2, belt', '£480.00', 'Paid', 'ok'], ['12 Aug', 'Lambswool scarf', '£78.00', 'Paid', 'ok'], ['4 Jul', 'Chore jacket, indigo', '£185.00', 'Refunded', 'plain']],
    tickets: [['#C-2214', 'Return — oat crew, size M', '3h 40m', 'Sam Oduya', 'warn'], ['#C-2190', 'Invoice address change', '—', 'Closed', 'ok'], ['#C-2144', 'Missing belt from ORD-76002', '—', 'Closed', 'ok']],
    messages: [['Tue 16:20', '“Return label is on its way.”', '#C-2214', 'Sam Oduya'], ['3 Sep 11:45', '“Last olive coat in a 40, held for you.”', 'ORD-77140', 'Sam Oduya'], ['12 Aug 09:15', '“Scarf shipped, one parcel.”', 'ORD-76002', 'Sam Oduya']],
    documents: [['DOC-7714', 'VAT receipt · ORD-77140', '96 KB', 'Issued', 'ok'], ['DOC-7712', 'Returns policy', '140 KB', 'Current', 'ok'], ['DOC-7600', 'VAT receipt · ORD-76002', '92 KB', 'Issued', 'ok']],
    forms: [['3 Sep 11:41', 'Terms of sale', 'v5.1', 'Accepted', 'ok'], ['12 Aug 09:10', 'Marketing e-mail', 'v2.0', 'Given', 'ok'], ['—', 'Data export request', 'v1.0', 'Not asked', 'plain']]
  },
  Distribution: {
    deliveries: [['CON-30188', 'Gdynia → Malmö', 'Wed 06:40', 'In transit', 'ok'], ['CON-30171', 'Gdynia → Aarhus', 'Thu 11:00', 'Loaded', 'plain'], ['CON-30140', 'Riga → Gdynia', '30 Aug', 'Delivered', 'ok']],
    orders: [['CON-30188', '18 pallets · 12.4 t', '24 180,00 SEK', 'In transit', 'ok'], ['CON-30171', '6 pallets · 4.1 t', '8 900,00 SEK', 'Loaded', 'plain'], ['CON-30140', '24 pallets · 17.8 t', '31 400,00 SEK', 'Delivered', 'ok']],
    invoices: [['INV-4412', 'August consignments', '18 420,00 SEK', 'Overdue 4 days', 'bad'], ['INV-4388', 'July consignments', '16 900,00 SEK', 'Paid 12 Aug', 'ok'], ['INV-4360', 'Overage · two consignments', '2 400,00 SEK', 'Paid 30 Jul', 'ok']],
    documents: [['DOC-4410', 'CMR · CON-30171', '118 KB', 'Needs signature', 'warn'], ['DOC-4402', 'CMR · CON-30188', '122 KB', 'Signed', 'ok'], ['DOC-4381', 'Insurance certificate', '96 KB', 'Expires 14 Aug 26', 'plain']],
    tickets: [['CLM-88', 'Two cases damaged · CON-30140', 'Assessor 2 d', 'Eva Lind', 'warn'], ['#D-1440', 'Slot change at Gdynia', '—', 'Closed', 'ok'], ['#D-1408', 'Temperature log request', '—', 'Closed', 'ok']],
    quotes: [['QUO-2210', 'Q4 framework rate, Baltic lanes', 'Rate card', 'Waiting on you', 'warn'], ['QUO-2188', 'Ad-hoc reefer, Riga → Malmö', '9 400,00 SEK', 'Accepted', 'ok'], ['QUO-2140', 'Warehousing, 40 pallet spaces', '12 000,00 SEK', 'Expired 31 Aug', 'plain']],
    messages: [['Today 04:20', '“Crossed Rødby on plan, ETA holds.”', 'CON-30188', 'Eva Lind'], ['Mon 09:44', '“CMR for 30171 needs your signature.”', 'DOC-4410', 'Eva Lind'], ['30 Aug 15:30', '“Claim filed with photos from Riga.”', 'CLM-88', 'Eva Lind']],
    forms: [['12 Aug 08:00', 'Framework agreement 2026', 'v2.0', 'Signed', 'ok'], ['12 Aug 08:02', 'Dangerous goods declaration', 'v1.4', 'Accepted', 'ok'], ['—', 'Direct debit mandate', 'v1.0', 'Not asked', 'plain']]
  },
  Agency: {
    orders: [['BRF-0212', 'Autumn campaign', 'Retainer', 'Your review', 'warn'], ['BRF-0208', 'Site refresh, phase 2', 'Retainer', 'In production', 'plain'], ['BRF-0201', 'Summer paid social', '£8,400.00', 'Live', 'ok']],
    quotes: [['QUO-1440', 'Microsite, additional 4 days', '£3,200.00', 'Waiting on you', 'warn'], ['QUO-1422', 'Autumn campaign estimate', '£24,000.00', 'Accepted', 'ok'], ['QUO-1400', 'Photography day rate', '£1,800.00', 'Expired 31 Aug', 'plain']],
    invoices: [['INV-2208', 'September retainer', '£6,400.00', 'Due Friday', 'warn'], ['INV-2190', 'August retainer', '£6,400.00', 'Paid 12 Aug', 'ok'], ['INV-2166', 'Paid social build', '£8,400.00', 'Paid 30 Jul', 'ok']],
    documents: [['DOC-4402', 'Scope of work, signed', '340 KB', 'Signed', 'ok'], ['DOC-4390', 'Brand asset handover', '12.4 MB', 'Delivered', 'ok'], ['DOC-4377', 'Media plan, Q4', '280 KB', 'Draft', 'plain']],
    messages: [['Today 08:02', '“Copy is trimmed to 42 characters.”', 'ITM-4410', 'Ines Vogel'], ['Wed 14:15', '“Cutdowns approved — thank you.”', 'ITM-4402', 'Owen Pratt'], ['Tue 10:40', '“Estimate for the microsite is in.”', 'QUO-1440', 'Owen Pratt']],
    tickets: [['#A-0912', 'Font licence for the microsite', '1 day', 'Owen Pratt', 'warn'], ['#A-0880', 'Analytics access', '—', 'Closed', 'ok'], ['#A-0866', 'Brand kit re-export', '—', 'Closed', 'ok']],
    bookings: [['Thu 12 Sep 15:00', 'Review call · autumn campaign', '45m', 'Confirmed', 'ok'], ['Tue 17 Sep 10:00', 'Photography day', '1 day', 'Waiting on you', 'warn'], ['Mon 19 Aug 11:00', 'Kick-off', '1h', 'Attended', 'plain']],
    forms: [['12 Aug 16:00', 'Master services agreement', 'v3.0', 'Signed', 'ok'], ['12 Aug 16:04', 'Approver list — two named', 'v1.1', 'Confirmed', 'ok'], ['—', 'Case study permission', 'v1.0', 'Not asked', 'plain']]
  },
  Freelancer: {
    orders: [['PRJ-018', 'Brand refresh · milestone 2 of 4', '20 000,00 zł', 'In progress', 'warn'], ['PRJ-011', 'Packaging artwork', '6 000,00 zł', 'Delivered', 'ok'], ['PRJ-004', 'Logo cleanup', '1 800,00 zł', 'Invoiced', 'ok']],
    quotes: [['QUO-018/2', 'Social templates, 12 pieces', '3 200,00 zł', 'Waiting on you', 'warn'], ['QUO-018/1', 'Brand refresh, four milestones', '20 000,00 zł', 'Accepted', 'ok'], ['QUO-011', 'Packaging artwork', '6 000,00 zł', 'Accepted', 'ok']],
    invoices: [['INV-018/1', 'Deposit · milestone 1', '4 000,00 zł', 'Paid 2 Sep', 'ok'], ['INV-018/2', 'Milestone 2', '6 000,00 zł', 'Draft', 'plain'], ['INV-011', 'Packaging artwork', '6 000,00 zł', 'Paid 14 Jul', 'ok']],
    documents: [['DOC-018-3', 'Wordmark files, milestone 2', '8.4 MB', 'Delivered', 'ok'], ['DOC-018-1', 'Audit and direction', '4.2 MB', 'Delivered', 'ok'], ['DOC-018-0', 'Agreement, signed', '340 KB', 'Signed', 'ok']],
    messages: [['Today 09:12', '“Two directions for the type system.”', 'PRJ-018', 'Anna Wolska'], ['Tue 17:40', '“Social templates quoted separately.”', 'QUO-018/2', 'Anna Wolska'], ['19 Aug 15:20', '“Milestone 1 delivered, direction B.”', 'PRJ-018', 'Anna Wolska']],
    forms: [['12 Aug 11:00', 'Terms and two-stage scope', 'v1.0', 'Accepted', 'ok'], ['12 Aug 11:02', 'Invoice details', 'v1.0', 'Confirmed', 'ok'], ['—', 'Portfolio permission', 'v1.0', 'Not asked', 'plain']],
    bookings: [['Fri 20 Sep 11:00', 'Call · type system read-through', '30m', 'Confirmed', 'ok'], ['Fri 6 Sep 11:00', 'Call · milestone 2 handover', '30m', 'Confirmed', 'ok'], ['12 Aug 10:00', 'Kick-off call', '1h', 'Attended', 'plain']]
  },
  Services: {
    orders: [['WO-8841', 'Boiler room · no hot water, floors 3–5', '£935.00', 'Engineer on site', 'warn'], ['WO-8802', 'Lift 2 door sensor', '£180.00', 'Signed off', 'ok'], ['WO-8770', 'Roof gutter clearance, block B', '£420.00', 'Signed off', 'ok']],
    bookings: [['Today 09:00–13:00', 'Reactive visit · boiler room', '4h', 'On site', 'warn'], ['Mon 16 Sep 08:00', 'Planned maintenance · AHU service', '1 day', 'Confirmed', 'ok'], ['Tue 1 Oct 08:00', 'Legionella sampling', '3h', 'Confirmed', 'ok']],
    quotes: [['QUO-8841', 'Legionella flush, floors 3–5', '£210.00', 'Waiting on you', 'warn'], ['QUO-8820', 'Pump replacement, primary circuit', '£640.00', 'Accepted', 'ok'], ['QUO-8744', 'LED relamp, car park', '£3,900.00', 'Expired 31 Aug', 'plain']],
    invoices: [['INV-6612', 'August reactive works', '£1,840.00', 'Due 14 Sep', 'warn'], ['INV-6588', 'Q3 planned maintenance', '£5,400.00', 'Paid 12 Aug', 'ok'], ['INV-6540', 'Gutter clearance, block B', '£420.00', 'Paid 30 Jul', 'ok']],
    tickets: [['REP-4410', 'No hot water, floors 3–5', '2h 20m', 'Dermot Kelly', 'warn'], ['REP-4408', 'Cold draught, reception', '1 day', 'Aled Pryce', 'warn'], ['REP-4402', 'Lift 2 door sensor', '—', 'Closed', 'ok']],
    documents: [['DOC-2210', 'Planned maintenance schedule, Q4', '264 KB', 'Current', 'ok'], ['DOC-2204', 'Gas safety certificate', '112 KB', 'Valid to 4 Mar 27', 'ok'], ['DOC-2188', 'Legionella risk assessment', '380 KB', 'Review due Oct', 'plain']],
    messages: [['Today 08:52', '“Flush needs approving before refill.”', 'WO-8841', 'Dermot Kelly'], ['Today 07:52', '“Two engineers on the way, ETA 09:15.”', 'WO-8841', 'Dispatch'], ['3 Sep 16:10', '“Lift sensor cleaned and tested.”', 'REP-4402', 'Aled Pryce']],
    forms: [['14 Apr 09:00', 'Site access and permit terms', 'v2.2', 'Accepted', 'ok'], ['14 Apr 09:04', 'Out-of-hours contact list', 'v1.6', 'Confirmed', 'ok'], ['—', 'Contractor induction 2027', 'v1.0', 'Not asked', 'plain']]
  },
  Events: {
    orders: [['EVT-2210', 'Company dinner · 180 guests · 14 Nov', '£18,800.00', 'Run sheet', 'warn'], ['EVT-2188', 'Summer party · 90 guests', '£7,400.00', 'Delivered', 'ok'], ['EVT-2140', 'Board away day · 24 guests', '£3,100.00', 'Delivered', 'ok']],
    bookings: [['Fri 14 Nov 17:00', 'Great Hall, exclusive use', '7h', 'Confirmed', 'ok'], ['Thu 2 Oct 10:00', 'Site visit and tasting', '2h', 'Waiting on you', 'warn'], ['Fri 20 Jun 18:00', 'Summer party', '6h', 'Delivered', 'ok']],
    quotes: [['QUO-2210', 'Company dinner, 180 guests', '£18,800.00', 'Accepted', 'ok'], ['QUO-2244', 'Late bar extension to 01:00', '£1,400.00', 'Waiting on you', 'warn'], ['QUO-2188', 'Summer party, 90 guests', '£7,400.00', 'Delivered', 'ok']],
    invoices: [['INV-2210/1', 'Deposit · 25%', '£4,200.00', 'Paid 19 Jun', 'ok'], ['INV-2210/2', 'Balance · company dinner', '£14,600.00', 'Due 31 Oct', 'warn'], ['INV-2188', 'Summer party, final', '£7,400.00', 'Paid 4 Jul', 'ok']],
    documents: [['DOC-1180', 'Licensed premises rules', '88 KB', 'Needs signature', 'warn'], ['DOC-1174', 'Run sheet, draft 2', '340 KB', 'With you to read', 'warn'], ['DOC-1160', 'Public liability certificate', '96 KB', 'Valid to 1 Jan 27', 'ok']],
    messages: [['Today 11:05', '“Run sheet draft two is with you.”', 'EVT-2210', 'Ruth Iversen'], ['Wed 15:20', '“Nine dietary notes so far — keep them coming.”', 'Guest list', 'Ruth Iversen'], ['19 Jun 09:15', '“Deposit received, date is yours.”', 'EVT-2210', 'Accounts']],
    forms: [['12 Jun 14:30', 'Hire terms and cancellation', 'v3.1', 'Accepted', 'ok'], ['12 Jun 14:34', 'Named event contacts', 'v1.0', 'Confirmed', 'ok'], ['—', 'Photography and filming consent', 'v1.2', 'Not asked', 'plain']]
  },
  Professional: {
    orders: [['MAT-2044', 'Statutory accounts, year to 31 Mar', 'Fixed fee', 'Drafting', 'warn'], ['MAT-2045', 'Corporation tax return CT600', 'Fixed fee', 'Waiting on accounts', 'plain'], ['MAT-1980', 'Payroll, monthly', '£240.00 / mo', 'Running', 'ok']],
    documents: [['REQ-118', 'Stock count sheet, year end', 'Awaited', 'Waiting on you', 'warn'], ['DOC-3312', 'Directors’ representation letter', '96 KB', 'Needs signature', 'warn'], ['DOC-3280', 'Draft accounts, year to 31 Mar', '1.4 MB', 'Draft', 'plain']],
    quotes: [['ENG-2044', 'Accounts, CT600 and payroll', '£9,600.00 / yr', 'Accepted', 'ok'], ['ENG-2088', 'R&D claim, year to 31 Mar', '£2,400.00', 'Waiting on you', 'warn'], ['ENG-1960', 'Company secretarial', '£600.00 / yr', 'Accepted', 'ok']],
    invoices: [['INV-4402', 'Quarterly fee, Jul–Sep', '£2,400.00', 'Paid 2 Aug', 'ok'], ['INV-4380', 'Payroll, August', '£240.00', 'Paid 1 Sep', 'ok'], ['INV-4360', 'Quarterly fee, Apr–Jun', '£2,400.00', 'Paid 4 May', 'ok']],
    bookings: [['Thu 3 Oct 10:00', 'Draft accounts walk-through', '1h', 'Confirmed', 'ok'], ['Tue 17 Dec 14:00', 'Filing sign-off', '30m', 'Provisional', 'plain'], ['Mon 14 Apr 12:00', 'Engagement meeting', '1h', 'Attended', 'plain']],
    messages: [['Today 09:30', '“Stock count sheet is the last item.”', 'REQ-118', 'Ingrid Vogt'], ['28 Aug 16:20', '“Draft accounts prepared for review.”', 'MAT-2044', 'Ingrid Vogt'], ['2 Jul 15:40', '“Six of seven items received, thank you.”', 'MAT-2044', 'Lena Faber']],
    forms: [['14 Apr 12:00', 'Engagement letter', 'v1.0', 'Signed', 'ok'], ['14 Apr 12:05', 'Anti-money-laundering identification', 'v2.0', 'Verified', 'ok'], ['—', 'Authority to file at Companies House', 'v1.1', 'Not asked', 'plain']]
  }
};

export const MOD_META = {
  orders: { cols: ['Ref', 'What', 'Value', 'State'], sub: 'Every job you have with us, newest first, with the state it is in.' },
  quotes: { cols: ['Ref', 'What for', 'Total', 'State'], sub: 'Nothing is worked or ordered until you accept it in writing.' },
  invoices: { cols: ['Ref', 'For', 'Amount', 'State'], sub: 'Paid, due and overdue, with the payment reference on every line.', foot: 'Card, transfer or direct debit. The reference is filled in for you.' },
  tickets: { cols: ['Ref', 'Subject', 'SLA left', 'With'], sub: 'Every ticket carries the clock it is measured against, and the person holding it.' },
  documents: { cols: ['Ref', 'Document', 'Size', 'State'], sub: 'Signed, issued and expiring paperwork, newest first.' },
  bookings: { cols: ['When', 'What', 'Length', 'State'], sub: 'What is booked, what it is for, and what you can still change.', foot: 'Changes up to 24 hours before are free and instant.' },
  messages: { cols: ['When', 'Message', 'About', 'From'], sub: 'Attached to the job they are about, so nothing important lives in e-mail.' },
  deliveries: { cols: ['Ref', 'Route', 'Due', 'State'], sub: 'Where each load is, and when it is due.' },
  loyalty: { cols: ['When', 'What', 'Value', 'State'], sub: 'What you have bought from us, and what that adds up to.' },
  forms: { cols: ['When', 'Form', 'Version', 'State'], sub: 'What you have agreed to, when, and how to withdraw it.', foot: 'Withdrawing a consent takes effect immediately and is logged.' }
};

export const SECTOR_GROUPS = [
  { label: 'Trade and repair', opts: [['Garage', 'Garage · workshop'], ['Services', 'Services · facilities management']] },
  { label: 'Hospitality and venue', opts: [['Restaurant', 'Restaurant'], ['Events', 'Events · venue and production']] },
  { label: 'Retail and distribution', opts: [['Shop', 'Retail · shop'], ['Distribution', 'Distribution · freight']] },
  { label: 'Professional', opts: [['Agency', 'Agency · creative'], ['Professional', 'Professional services'], ['Freelancer', 'Freelancer · sole trader']] },
  { label: 'Multi-line', opts: [['Mixed', 'Mixed · three business lines']] }
];

/* Who the portal serves. Independent of sector — a venue sells to companies and to
   individuals, and the two need different modules, terms and ways in. */

export const AUD_DEFAULT = {
  Garage: 'b2c', Services: 'b2b', Restaurant: 'b2c', Shop: 'b2c', Distribution: 'b2b',
  Events: 'mixed', Agency: 'b2b', Professional: 'b2b', Freelancer: 'b2b', Mixed: 'mixed'
};

export const AUD = {
  b2c: {
    label: 'B2C · individuals',
    mods: ['orders', 'bookings', 'deliveries', 'loyalty', 'invoices', 'messages', 'tickets', 'forms', 'documents', 'quotes'],
    strip: { label: 'Personal account', rows: [['Saved card', '•••• 8821'], ['Loyalty', '1,240 pts'], ['Addresses', '2'], ['Pays', 'on order']] },
    access: [['Magic link by e-mail', 'default', 'ok'], ['Password and account', 'optional', 'ok'], ['Job link, no account', '30 days', 'warn']],
    entryDefault: 'magic',
    note: 'One person, one account. Prices shown with tax, payment taken up front.'
  },
  b2b: {
    label: 'B2B · companies',
    mods: ['orders', 'quotes', 'invoices', 'documents', 'deliveries', 'tickets', 'messages', 'bookings', 'forms'],
    strip: { label: 'Business account', rows: [['Payment terms', 'net 30'], ['Credit used', '4,180 / 10,000'], ['Users on account', '4'], ['Approvers', '2 named']] },
    access: [['Password and account', 'default', 'ok'], ['Named approvers', '2 required', 'ok'], ['Job link, no account', 'off', 'plain']],
    entryDefault: 'password',
    note: 'Several people per company, a purchase-order field, credit terms and named approvers.'
  },
  mixed: {
    label: 'Mixed · both',
    mods: ['orders', 'bookings', 'quotes', 'invoices', 'deliveries', 'documents', 'messages', 'tickets', 'loyalty', 'forms'],
    strip: { label: 'Account · business and personal', rows: [['Terms', 'net 14'], ['Saved card', '•••• 4417'], ['Users', '3'], ['Loyalty', '640 pts']] },
    access: [['Password and account', 'default', 'ok'], ['Magic link by e-mail', 'on', 'ok'], ['Job link, no account', '30 days', 'warn']],
    entryDefault: 'password',
    note: 'Both audiences on one deployment: companies get terms and approvers, walk-in customers pay up front.'
  }
};

export const SWATCHES = [
  ['#B4451F', 'Rust'], ['#8A2B1C', 'Brick'], ['#0E5C4A', 'Forest'],
  ['#16457A', 'Navy'], ['#C4342B', 'Signal red'], ['#4B3F8F', 'Violet'], ['#1F2429', 'Ink']
];
