<?= partial('partials/head', ['h1' => 'How the library app works', 'eyebrow' => 'Everyday situations', 'backLink' => [url('/settings'), 'Settings']]) ?>

<div class="flows">
  <section class="card flow">
    <h2 class="h3"><span class="step-no">1</span>Someone wants to borrow a book</h2>
    <ol>
      <li>Tap <strong>Lend</strong>.</li>
      <li>Find the member by name, phone or card number.</li>
      <li>Find the book, or tap the scan button and point the camera at its barcode.</li>
      <li>Choose 1 week, 2 weeks, or pick a date, then tap <strong>Lend this book</strong>.</li>
    </ol>
    <p class="muted">If the member already has the most books allowed, has late books, or their card has run out, the app says so and asks them to sort that out first.</p>
  </section>

  <section class="card flow">
    <h2 class="h3"><span class="step-no">2</span>A book comes back</h2>
    <ol>
      <li>Tap <strong>Take back</strong> on Home, or open <strong>Books</strong>.</li>
      <li>Search or scan the book.</li>
      <li>On a phone, swipe the book left and tap <strong>Returned</strong>. On a computer, press <strong>Returned</strong>.</li>
    </ol>
    <p class="muted">The book shows as On the shelf, ready for the next person.</p>
  </section>

  <section class="card flow">
    <h2 class="h3"><span class="step-no">3</span>A book is late</h2>
    <ol>
      <li>Late books show under <strong>Late returns</strong> on Home.</li>
      <li>Tap the book to open it.</li>
      <li>If the member is there with it, tap <strong>Mark as returned</strong>. If not, send a reminder SMS or tap <strong>Give 1 more week</strong>.</li>
    </ol>
  </section>

  <section class="card flow">
    <h2 class="h3"><span class="step-no">4</span>New books arrive</h2>
    <ol>
      <li>Tap <strong>Add book</strong>.</li>
      <li>Scan the barcode, or type the title and author.</li>
      <li>Tap <strong>Take or choose a photo</strong> and photograph the front cover, so the book is easy to spot. If you skip the photo, the app looks for the cover online from the ISBN or barcode.</li>
      <li>Tap <strong>Save and add another</strong> to go through a whole box quickly.</li>
    </ol>
  </section>

  <section class="card flow">
    <h2 class="h3"><span class="step-no">5</span>Someone joins online</h2>
    <ol>
      <li>Share the sign-up link from <strong>Settings</strong>, for example on WhatsApp or on a poster at the desk.</li>
      <li>They type their name and phone number and get their card number straight away.</li>
      <li>New members show under <strong>Members</strong>, <strong>Joined online</strong>. If an account shouldn't be there, open it and tap <strong>Deactivate account</strong>. It can be reactivated any time.</li>
    </ol>
  </section>
</div>
