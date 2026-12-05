/* Annual insert uses exactly the same external card size. */
.booklet { margin-top: 8mm; page-break-inside: avoid; }
.booklet + .booklet { margin-top: 4mm; }
.strip { position: relative; box-sizing: content-box; width: 85.1mm; height: 53.48mm; border: .25mm solid #819b83; background: #fffefa; overflow: hidden; }
.strip-header { position: absolute; left: 3mm; right: 3mm; top: 2mm; }
.strip h2 { margin: 0; font-size: 3.2mm; line-height: 4mm; color: {{ $palette['primary'] }}; }
.strip p { margin: .5mm 0 0; font-size: 2.1mm; line-height: 2.5mm; }
.strip table { position: absolute; left: 3mm; top: 12mm; width: 79.1mm; border-collapse: collapse; table-layout: fixed; }
.strip td { width: 39.55mm; height: 5.25mm; padding: 0; font-size: 2.5mm; line-height: 3mm; white-space: nowrap; vertical-align: middle; }
.rubric-line { display: inline-block; width: 25mm; height: 3mm; vertical-align: bottom; border-bottom: .2mm solid #889987; }
.strip .note { position: absolute; left: 3mm; right: 3mm; top: 45.5mm; margin: 0; padding-top: 1mm; border-top: .2mm solid #d5dfd0; font-size: 2mm; line-height: 2.5mm; }
