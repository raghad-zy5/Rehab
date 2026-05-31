<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?redirect=booking.php");
    exit();
}
?>

<!doctype html>
<html lang="en" dir="ltr">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Book your Appointment</title>
    <link rel="icon" type="image/x-icon" href="images/logo-removebg-preview.png">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="booking.css">
    <link rel="stylesheet" href="main.css">

    <script type="text/javascript">
      function googleTranslateElementInit() {
        new google.translate.TranslateElement({
          pageLanguage: 'en',
          includedLanguages: 'en,ar',
          autoDisplay: false
        }, 'google_translate_element');
      }
    </script>
    <script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>
  </head>

  <body>
    <nav class="navbar">
      <div class="nav-container">
        <a href="#home" class="logo">
          <img src="images/logo-removebg-preview.png" alt="Rehab Smart" class="logo-img">
          <div class="logo-text">
            <span class="brand-rehab">Rehab Smart</span>
          </div>
        </a>

        <ul class="nav-menu" id="navMenu">
          <li><a href="main.html"><i class="fas fa-home"></i> Home</a></li>
          <li><a href="director.html"><i class="fas fa-user-md"></i> Director</a></li>
          <li><a href="Insurance.html"><i class="fa-solid fa-shield-halved"></i> Insurance</a></li>

          <li class="departments-link">
            <a href="#departments"><i class="fas fa-layer-group"></i> Departments</a>
            <div class="departments-dropdown">
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-child"></i></div><a href="pediatrics.html">Pediatric Rehabilitation Unit</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-spider"></i></div><a href="Spider.html">Spider machine</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-user-friends"></i></div><a href="Adult.html">Adult Rehabilitation Unit</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-dumbbell"></i></div><a href="Exercise.html">Therapeutic Exercise Unit</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-brain"></i></div><a href="Behavioral.html">Behavioral Therapy Unit</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-comment-dots"></i></div><a href="Speech.html">Speech Therapy Unit</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-hand-holding-heart"></i></div><a href="Occupational.html">Occupational Therapy Unit</a></div>
              <div class="dept-item"><div class="dept-icon"><i class="fas fa-female"></i></div><a href="Women.html">Women's Section</a></div>
            </div>
          </li>

          <li><a href="contact.html"><i class="fas fa-phone"></i> Contact</a></li>
          <li><a href="booking.html" class="book-btn"><i class="fas fa-calendar-check"></i> Book Appointment</a></li>
        </ul>

        <div class="navbar-actions">
          <div class="lang-switcher">
            <div class="lang-btn ar active" onclick="setLang('ar')">AR</div>
            <div class="lang-btn en" onclick="setLang('en')">EN</div>
          </div>

          <button class="mobile-toggle" onclick="toggleMobileMenu()">
            <i class="fas fa-bars"></i>
          </button>
        </div>
      </div>
    </nav>

    <main class="booking-shell">
      <section class="booking-panel" aria-label="Book an appointment">
        <section class="topbar">
          <div>
            <p class="eyebrow">Appointment System</p>
            <h1>Book your appointment in a few simple steps</h1>
          </div>
        </section>

        <nav class="stepper" aria-label="Booking steps">
          <button class="step is-active" data-step="0" type="button">
            <span class="step-index">1</span>
            <span>Your Details</span>
          </button>
          <button class="step" data-step="1" type="button">
            <span class="step-index">2</span>
            <span>Service</span>
          </button>
          <button class="step" data-step="2" type="button">
            <span class="step-index">3</span>
            <span>Appointment</span>
          </button>
          <button class="step" data-step="3" type="button">
            <span class="step-index">4</span>
            <span>Confirmation</span>
          </button>
        </nav>

        <form id="bookingForm" novalidate>
          <section class="booking-step is-visible" data-panel="0">
            <div class="section-heading">
              <h2>Enter your information</h2>
              <p>We will use these details to contact you and confirm your booking.</p>
            </div>

            <div class="form-grid">
              <label class="field">
                <span>Full Name</span>
                <input id="fullName" name="fullName" type="text" placeholder="Example: Bilal Samara" required />
              </label>

              <label class="field">
                <span>Mobile Number</span>
                <div class="phone-row">
                  <select id="countryCode" aria-label="Country code">
                    <option value="+972">+972</option>
                    <option value="+970">+970</option>
                    <option value="+962">+962</option>
                  </select>
                  <input id="phone" name="phone" type="tel" placeholder="Example: 599230793" required />
                </div>
              </label>

              <label class="field">
                <span>Email <em>optional</em></span>
                <input id="email" name="email" type="email" placeholder="name@example.com" />
              </label>

              <label class="field">
                <span>Does the patient have insurance?</span>
                <select id="insuranceStatus" name="insuranceStatus">
                  <option value="no">No insurance</option>
                  <option value="yes">Has insurance</option>
                </select>
              </label>

              <label class="field">
                <span>Initial Notes <em>optional</em></span>
                <textarea id="earlyNotes" rows="4" placeholder="Write any symptoms or important details..."></textarea>
              </label>
            </div>
          </section>

          <section class="booking-step" data-panel="1">
            <div class="section-heading">
              <h2>Choose department and service</h2>
              <p>Select the right department, then choose the service you want to book.</p>
            </div>

            <div class="split-layout">
              <div>
                <h3 class="list-title">Departments</h3>
                <div class="choice-list" id="departmentList"></div>
              </div>

              <div>
                <h3 class="list-title">Services</h3>
                <div class="choice-list" id="serviceList"></div>
              </div>
            </div>
          </section>

          <section class="booking-step" data-panel="2">
            <div class="section-heading">
              <h2>Choose date and time</h2>
              <p>Select the appointment time that works best for you.</p>
            </div>

            <div class="calendar-card">
              <div class="month-row">
                <button class="icon-button" type="button" aria-label="Previous month">
                  <svg viewBox="0 0 24 24"><path d="m15 18-6-6 6-6" /></svg>
                </button>
                <strong>May 2026</strong>
                <button class="icon-button" type="button" aria-label="Next month">
                  <svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></svg>
                </button>
              </div>

              <div class="date-strip" id="dateStrip"></div>

              <div class="appointment-head">
                <span id="selectedDateLabel">Monday, May 4</span>
                <span>18 available appointments</span>
              </div>

              <div class="recommended">
                <p>Recommended for you</p>
                <div class="time-grid" id="recommendedTimes"></div>
              </div>

              <div class="time-grid" id="timeGrid"></div>
            </div>
          </section>

          <section class="booking-step" data-panel="3">
            <div class="section-heading">
              <h2>Confirm your details</h2>
              <p>Review your appointment details and complete the booking.</p>
            </div>

            <div class="confirm-layout">
              <div class="form-grid">
                <label class="field">
                  <span>Full Name</span>
                  <input id="confirmName" type="text" placeholder="Example: Bilal Samara" />
                </label>

                <label class="field">
                  <span>Mobile Number</span>
                  <input id="confirmPhone" type="tel" placeholder="Example: 0598 123 456" />
                </label>

                <label class="field field-wide">
                  <span>Visit Notes <em>optional</em></span>
                  <textarea id="visitNotes" rows="5" placeholder="Allergies, symptoms, or anything the center should know..."></textarea>
                </label>
              </div>

              <aside class="receipt" aria-label="Appointment summary">
                <h3>Appointment Summary</h3>

                <dl>
                  <div>
                    <dt>Service</dt>
                    <dd id="receiptService">Not selected</dd>
                  </div>
                  <div>
                    <dt>Date</dt>
                    <dd id="receiptDate">Not selected</dd>
                  </div>
                  <div>
                    <dt>Time</dt>
                    <dd id="receiptTime">Not selected</dd>
                  </div>
                  <div>
                    <dt>Duration</dt>
                    <dd id="receiptDuration">30 minutes</dd>
                  </div>
                  <div>
                    <dt>Insurance</dt>
                    <dd id="receiptInsurance">No insurance</dd>
                  </div>
                </dl>

                <div class="price-lines">
                  <div>
                    <span>Service Price</span>
                    <strong id="basePrice">70 ILS</strong>
                  </div>

                  <div class="total">
                    <span>Total Amount</span>
                    <strong id="totalPrice">70 ILS</strong>
                  </div>
                </div>
              </aside>
            </div>
          </section>

          <section class="actions">
            <button class="secondary-button" id="backButton" type="button">Back</button>
            <button class="primary-button" id="nextButton" type="button">Next</button>
          </section>
        </form>
      </section>
    </main>

    <footer class="footer reveal" id="contact">
      <div class="footer-container">
        <div class="footer-section about reveal-left">
          <div class="footer-logo">
            <img src="images/logo-removebg-preview.png" alt="Rehab Smart" class="logo-img"> Rehab Smart
          </div>
          <p>Royal Care is a leading physical therapy center dedicated to providing personalized rehabilitation services using advanced techniques and expert care.</p>

          <div class="social-links">
            <a href="https://www.facebook.com/royalcare1/" target="_blank" class="icon-facebook"><i class="fab fa-facebook-f"></i></a>
            <a href="https://www.instagram.com/pt.belalsamara" target="_blank" class="icon-instagram"><i class="fab fa-instagram"></i></a>
            <a href="https://www.instagram.com/royal.care25?igsh=MWZodnRoczg3ejVjNA==" target="_blank" class="icon-instagram"><i class="fab fa-instagram"></i></a>
            <a href="https://wa.me/972599230793" target="_blank" class="icon-whatsapp"><i class="fab fa-whatsapp"></i></a>
          </div>
        </div>

        <div class="footer-section links reveal">
          <h3>Quick Links</h3>
          <ul>
            <li><a href="main.html#home">Home</a></li>
            <li><a href="main.html#about-us">About Us</a></li>
            <li><a href="main.html#departments">Departments</a></li>
            <li><a href="contact.html">Contact Us</a></li>
            <li><a href="booking.html">Book Appointment</a></li>
            <li><a href="Insurance.html">Insurance</a></li>
            <li><a href="main.html#branches">Branches</a></li>
          </ul>
        </div>

        <div class="footer-section contact-info reveal-right">
          <h3>Contact Info</h3>
          <p><i class="fas fa-map-marker-alt"></i> Palestine, Jenin, Interior Roundabout, Al-Adel Building<br>Palestine, Jenin, University Tower, opposite the garage complex, 2nd floor</p>
          <p><i class="fas fa-phone"></i> 00972599230793</p>
          <p><i class="fas fa-phone"></i> 00970594090910</p>
          <p><i class="fas fa-envelope"></i> royal_care1@hotmail.com</p>
        </div>
      </div>

      <div class="footer-bottom">
        <p>All Rights Reserved &copy; 2026 Rehab Smart Center</p>
      </div>
    </footer>

    <div id="google_translate_element" style="display:none"></div>
    <div class="toast" id="toast" role="status" aria-live="polite">Booking data is ready for backend integration</div>

    <script src="booking.js"></script>
    <script>
      let currentLang = 'en';

      function googleTranslateElementInit() {
        new google.translate.TranslateElement({
          pageLanguage: 'en',
          includedLanguages: 'en,ar',
          autoDisplay: false
        }, 'google_translate_element');
      }

      function waitForTranslate(callback) {
        const check = setInterval(() => {
          const select = document.querySelector('.goog-te-combo');
          if (select) {
            clearInterval(check);
            callback(select);
          }
        }, 300);
      }

      function setLang(lang) {
        document.querySelectorAll('.lang-btn').forEach(btn => {
          btn.classList.remove('active');
        });

        document.querySelector(`.lang-btn.${lang}`).classList.add('active');

        waitForTranslate((select) => {
          select.value = lang;
          select.dispatchEvent(new Event('change'));
        });

        console.log("Language switched to: " + lang);
      }

      function toggleMobileMenu() {
        const navMenu = document.getElementById('navMenu');
        const toggleIcon = document.querySelector('.mobile-toggle i');
        navMenu.classList.toggle('active');

        if (navMenu.classList.contains('active')) {
          toggleIcon.classList.replace('fa-bars', 'fa-times');
        } else {
          toggleIcon.classList.replace('fa-times', 'fa-bars');
        }
      }

      window.addEventListener('scroll', function() {
        const navbar = document.querySelector('.navbar');
        const hero = document.querySelector('.hero');
        const heroHeight = hero ? hero.offsetHeight : 0;

        if (window.scrollY > (heroHeight - 80)) {
          navbar.classList.add('scrolled');
        } else {
          navbar.classList.remove('scrolled');
        }
      });

      document.querySelectorAll('a[href^="#"]').forEach(a => {
        a.addEventListener('click', function(e) {
          e.preventDefault();
          const targetAttr = this.getAttribute('href');
          if (targetAttr === "#") return;
          const target = document.querySelector(targetAttr);

          if (target) {
            target.scrollIntoView({ behavior: 'smooth' });
            document.getElementById('navMenu').classList.remove('active');
          }
        });
      });

      const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            entry.target.classList.add('visible');
          }
        });
      }, {
        threshold: 0.1,
        rootMargin: "0px 0px -50px 0px"
      });

      document.querySelectorAll('.reveal, .reveal-left, .reveal-right, .reveal-stagger').forEach(el => {
        revealObserver.observe(el);
      });

      function toggleDeviceDetails(cardId) {
        const card = document.getElementById(cardId);
        if (!card) return;

        card.classList.toggle('active-details');

        const btn = card.querySelector('.details-toggle-btn');

        if (card.classList.contains('active-details')) {
          btn.innerHTML = '<i class="fas fa-times-circle"></i> Close';
          btn.style.background = '#e6eb49';
          btn.style.color = '#334155';
        } else {
          btn.innerHTML = '<i class="fas fa-info-circle"></i> Details';
          btn.style.background = '#cfd2d5';
          btn.style.color = '#334155';
        }
      }
    </script>
  </body>
</html>
