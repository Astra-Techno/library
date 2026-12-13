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
      <li>If the member is there with it, tap <strong>Mark as returned</strong>. If not, tap <strong>Remind on WhatsApp</strong> or <strong>Give 1 more week</strong>.</li>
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
      <li>They type their name and phone number, choose a PIN, and get their card number straight away. They are signed in to their member pages on that phone.</li>
      <li>New members show under <strong>Members</strong>, <strong>Joined online</strong>. If an account shouldn't be there, open it and tap <strong>Deactivate account</strong>. It can be reactivated any time.</li>
    </ol>
  </section>

  <section class="card flow">
    <h2 class="h3"><span class="step-no">6</span>A member wants to use the app</h2>
    <ol>
      <li>Open the member's page and, under <strong>Member sign-in</strong>, let them type a PIN of 4 to 6 numbers twice. Tap <strong>Set PIN</strong>.</li>
      <li>Give them the member sign-in link from <strong>Settings</strong>. They sign in with their phone or card number and that PIN.</li>
      <li>If they forget the PIN, set a new one the same way. This also unlocks the account after too many wrong tries.</li>
    </ol>
    <p class="muted">Members see their books and due dates, their card with a barcode you can scan at the desk, and the books in the library. They can add a picture, add a week to a book, hold a book that's lent out, and ask for a card renewal.</p>
  </section>

  <section class="card flow">
    <h2 class="h3"><span class="step-no">7</span>A held book comes back</h2>
    <ol>
      <li>Mark it returned as usual. The app says who it's kept for and sends them a message in their app.</li>
      <li>Keep it at the desk. It shows as <strong>Keep for</strong> and the member's name, and Home shows how many books are kept.</li>
      <li>When they come, tap <strong>Lend it to</strong> and their name on the book's page.</li>
    </ol>
    <p class="muted">If they don't come in time, the book goes to the next person in line, or back to the shelf. Members who ask to renew their card show on Home and under <strong>Members</strong>, <strong>Asked to renew</strong>.</p>
  </section>
</div>
