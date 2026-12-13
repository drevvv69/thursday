<footer class="site-footer">
  <div class="site-footer-inner">
    <div class="site-footer-grid">
      <section class="site-footer-brand">
        <h2>Municipality of Victoria</h2>
        <p class="site-footer-location">Oriental Mindoro, Philippines</p>
        <p>Committed to transparent, equitable, and responsive governance for every citizen of Victoria.</p>
        <a class="site-footer-social" href="https://www.facebook.com/LGUVictoriaOrMin" target="_blank" rel="noopener noreferrer"><span aria-hidden="true">f</span> Official Facebook Page</a>
      </section>

      <section class="site-footer-section">
        <h3>Quick Links</h3>
        <nav aria-label="Quick links">
          <a href="{{ $homeUrl }}">Home</a>
          <span>About Victoria</span>
          <span>E-Services</span>
          <span>Transparency</span>
          <span>News &amp; Updates</span>
        </nav>
      </section>

      <section class="site-footer-section">
        <h3>Government Offices</h3>
        <div class="site-footer-office-list">
          <span>Mayor's Office</span>
          <span>Municipal Council</span>
          <span>MENRO</span>
          <span>MDRRMO</span>
          <span>Municipal Health Office</span>
          <span>MPDO</span>
          <span>MSWDO</span>
        </div>
      </section>

      <section class="site-footer-section site-footer-contact">
        <h3>Municipal Mayor's Office</h3>
        <p><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12Z"/><circle cx="12" cy="9" r="2.2"/></svg><span>Municipal Hall, Victoria, Oriental Mindoro</span></p>
        <p><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h4l2 5-2.5 2a15 15 0 0 0 5.5 5.5l2-2.5 5 2v4c0 1.1-.9 2-2 2C10 21 3 14 3 5c0-1.1.9-2 2-2Z"/></svg><a href="tel:0433984691">043-398-4691</a></p>
        <p><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h1m4 0h1m-6 4h1m4 0h1m-6 7v-4h4v4"/></svg><span>LGU Victoria, Oriental Mindoro</span></p>
        <p><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg><a href="mailto:municipalmayorsoffice2025@gmail.com">municipalmayorsoffice2025@gmail.com</a></p>
        <p><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>Mon – Fri&nbsp; | &nbsp;8:00 AM – 5:00 PM</span></p>
        <div class="site-footer-badges">
          <span class="site-footer-badge foi"><b aria-hidden="true">✓</b> FOI Compliant</span>
        </div>
      </section>
    </div>
    <div class="site-footer-bottom">
      <p>&copy; {{ now()->year }} Municipality of Victoria, Oriental Mindoro. All rights reserved. <span aria-hidden="true">|</span> Republic of the Philippines</p>
      <nav aria-label="Legal and information links">
        <a href="{{ route('terms.show') }}" data-legal-dialog="terms-dialog">Terms of Use</a>
        <a href="{{ route('privacy.show') }}" data-legal-dialog="privacy-dialog">Privacy Policy</a>
        <a href="{{ route('foi.show') }}">FOI Manual</a>
      </nav>
    </div>
  </div>
</footer>
@include('partials.legal-dialogs')
