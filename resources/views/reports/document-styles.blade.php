<style>
    .report-document { background: #fff; color: #18251e; border: 1px solid #e5dfd6; border-radius: 1rem; padding: clamp(1rem, 4vw, 2rem); overflow-wrap: anywhere; }
    .report-document-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-block-end: 1rem; border-block-end: 2px solid #166534; }
    .report-document h2 { font-size: 1.35rem; font-weight: 800; margin: 0; }
    .report-document h3 { font-size: 1rem; font-weight: 750; margin: 0 0 .4rem; }
    .report-document-header p { color: #43554a; font-size: .875rem; margin-block-start: .3rem; }
    .report-metadata { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; padding: .85rem; margin-block-start: 1rem; border-radius: .75rem; background: #f3efe8; }
    .report-metadata dt { color: #405349; font-size: .8rem; }
    .report-metadata dd { font-weight: 650; margin: 0; }
    .report-section { margin-block-start: 1.2rem; padding-block-start: 1rem; border-block-start: 1px solid #e5dfd6; }
    .report-section p { white-space: pre-wrap; margin: 0; }
    .report-section ul { padding-inline-start: 1.2rem; }
    .report-assets { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: .75rem; padding: 0 !important; list-style: none; }
    .report-assets li { border: 1px solid #e5dfd6; border-radius: .75rem; padding: .65rem; break-inside: avoid; }
    .report-assets img { display: block; width: 100%; max-height: 16rem; object-fit: contain; }
    .report-assets a { display: inline-flex; align-items: center; min-height: 2.75rem; color: #166534; text-decoration: underline; }
    .report-brand-image { width: auto; max-width: min(35%, 7rem); max-height: 4.5rem; object-fit: contain; }
    .report-default-logo { flex: none; max-width: 35%; height: auto; object-fit: contain; }
    .report-document-brand { display: grid; flex: none; justify-items: center; gap: .2rem; max-width: 30%; font-size: .75rem; font-weight: 750; }
    .report-document-brand img { max-width: 100%; }
    @media (max-width: 360px) {
        .report-document-header { gap: .5rem; }
        .report-document h2 { font-size: 1.1rem; }
        .report-metadata { gap: .5rem; }
    }
    .report-signoff { display: flex; gap: 1rem; margin-block-start: 1.5rem; }
    @page { size: A4; margin: 15mm; }
    @media print {
        .report-no-print { display: none !important; }
        .report-document { border: 0; padding: 0; }
        .report-document h3 { break-after: avoid; }
        .report-metadata, .report-document-header, .report-signoff { break-inside: avoid; }
    }
</style>
