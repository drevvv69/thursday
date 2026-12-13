<footer class="system-footer {{ $footerClass ?? '' }}">
  <p>&copy; 2026 Municipality of Victoria, Oriental Mindoro · Citizen Concern &amp; Ordinance Matching System</p>
  <nav aria-label="Municipal information">
    <a class="system-footer-contact" href="tel:0433984691">Municipal Hall: 043-398-4691</a>
    <span class="system-footer-legal-links">
      <a href="{{ route('terms.show') }}" data-legal-dialog="terms-dialog">Terms of Use</a>
      <a href="{{ route('privacy.show') }}" data-legal-dialog="privacy-dialog">Privacy Policy</a>
      <a href="{{ route('foi.show') }}">FOI Manual</a>
    </span>
  </nav>
</footer>
@include('partials.legal-dialogs')
