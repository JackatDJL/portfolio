@extends('statamic::layout')

@section('title', 'Bewerbungen')

@section('content')
<div class="app-application-index" data-application-index data-url="{{ $dataUrl }}">
    <header class="app-application-index__header">
        <div>
            <h1>Bewerbungen</h1>
            <p>Nach Unternehmen, Position, Kontakt, Lebenslauf oder Status sortieren.</p>
        </div>
        <div class="app-application-index__actions">
            <a class="btn-primary" href="{{ $createUrl }}">Eintrag erstellen</a>
        </div>
    </header>

    <section class="app-application-index__panel" aria-label="Bewerbungen">
        <div class="app-application-index__toolbar">
            <label class="app-application-index__search">
                <span class="sr-only">Bewerbungen suchen</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.4"></circle><path d="m16 16 4.1 4.1"></path></svg>
                <input type="search" placeholder="Suchen …" autocomplete="off" data-search>
            </label>
            <label class="app-application-index__filter">
                <span class="sr-only">Nach Status filtern</span>
                <select data-status-filter>
                    <option value="all">Alle Status</option>
                    <option value="draft">Entwurf</option>
                    <option value="ready">Bereit</option>
                    <option value="sent">Versendet</option>
                    <option value="interview">Gespräch</option>
                    <option value="accepted">Zusage</option>
                    <option value="rejected">Absage</option>
                    <option value="withdrawn">Zurückgezogen</option>
                    <option value="overdue">Überfällig</option>
                </select>
            </label>
            <p class="app-application-index__count" data-count aria-live="polite">Bewerbungen werden geladen …</p>
        </div>

        <p class="app-application-index__message" role="status" aria-live="polite" data-message>Lade Bewerbungen …</p>
        <button class="btn app-application-index__retry" type="button" data-retry hidden>Erneut laden</button>

        <div class="app-application-index__table-wrap" data-table-wrap hidden>
            <table class="app-application-index__table">
                <thead>
                    <tr>
                        <th scope="col" data-heading="reference" aria-sort="none"><button type="button" data-sort="reference">Interne Referenz <span aria-hidden="true"></span></button></th>
                        <th scope="col" data-heading="organisation" aria-sort="none"><button type="button" data-sort="organisation">Unternehmen <span aria-hidden="true"></span></button></th>
                        <th scope="col" data-heading="position" aria-sort="none"><button type="button" data-sort="position">Position / Anlass <span aria-hidden="true"></span></button></th>
                        <th scope="col" data-heading="last_correspondence" aria-sort="none"><button type="button" data-sort="last_correspondence">Letzte Korrespondenz <span aria-hidden="true"></span></button></th>
                        <th scope="col" data-heading="cv" aria-sort="none"><button type="button" data-sort="cv">Lebenslauf <span aria-hidden="true"></span></button></th>
                        <th scope="col" data-heading="status" aria-sort="ascending"><button type="button" data-sort="status">Status <span aria-hidden="true">↑</span></button></th>
                    </tr>
                </thead>
                <tbody data-rows></tbody>
            </table>
            <p class="app-application-index__empty" data-empty hidden>Keine Bewerbungen für diese Suche.</p>
        </div>
    </section>
</div>
@endsection
