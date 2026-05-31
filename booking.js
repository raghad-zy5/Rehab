const departments = [
  {
    id: "pediatric-physio",
    title: "علاج طبيعي أطفال",
    subtitle: "جلسات علاج طبيعي متخصصة للأطفال",
    services: [
      { id: "ped-session", title: "علاج طبيعي أطفال", duration: 45, price: 70 },
    ],
  },
  {
    id: "adult-physio",
    title: "علاج طبيعي كبار",
    subtitle: "جلسات علاج طبيعي للبالغين",
    services: [
      { id: "adult-session", title: "علاج طبيعي كبار", duration: 45, price: 70 },
    ],
  },
  {
    id: "spine-physio",
    title: "علاج طبيعي عظام وعمود فقري",
    subtitle: "علاج متخصص لمشاكل العظام والعمود الفقري — حالة واحدة فقط",
    services: [
      { id: "spine-session", title: "علاج طبيعي عظام وعمود فقري", duration: 45, price: 90 },
    ],
  },
  {
    id: "occupational",
    title: "علاج وظيفي",
    subtitle: "جلسات علاج وظيفي متخصصة — عطلة الثلاثاء",
    offDay: 2, // Tuesday = 2
    services: [
      { id: "occ-session", title: "علاج وظيفي", duration: 45, price: 80 },
    ],
  },
  {
    id: "speech",
    title: "علاج نطق",
    subtitle: "جلسات علاج النطق واللغة — عطلة الاثنين",
    offDay: 1, // Monday = 1
    services: [
      { id: "speech-session", title: "علاج نطق", duration: 45, price: 75 },
    ],
  },
  {
    id: "special-ed",
    title: "تربية خاصة وتعديل سلوك",
    subtitle: "برامج تربية خاصة وتعديل السلوك — عطلة الاثنين",
    offDay: 1, // Monday = 1
    services: [
      { id: "special-session", title: "تربية خاصة وتعديل سلوك", duration: 45, price: 75 },
    ],
  },
];

// ============================================================
// توليد الأوقات: 8:00 AM - 8:00 PM | 45 دقيقة | بريك 12:00-12:30
// ============================================================
function generateTimeSlots() {
  const slots      = [];
  let current      = 8 * 60;
  const end        = 20 * 60;
  const breakStart = 12 * 60;
  const breakEnd   = 12 * 60 + 30;
  const duration   = 45;

  while (current + duration <= end) {
    if (current < breakEnd && current + duration > breakStart) {
      current = breakEnd;
      continue;
    }
    const hours   = Math.floor(current / 60);
    const minutes = current % 60;
    const ampm    = hours < 12 ? "AM" : "PM";
    const h12     = hours > 12 ? hours - 12 : hours === 0 ? 12 : hours;
    const label   = `${h12}:${minutes.toString().padStart(2, "0")} ${ampm}`;
    const value   = `${hours.toString().padStart(2, "0")}:${minutes.toString().padStart(2, "0")}:00`;
    slots.push({ label, value });
    current += duration;
  }
  return slots;
}

const ALL_SLOTS   = generateTimeSlots();
const RECOMMENDED = ALL_SLOTS.slice(0, 3).map(s => s.label);

// ============================================================
// توليد التواريخ — الجمعة عطلة + يوم القسم
// ============================================================
function generateDates() {
  const dayNames   = ["Sun","Mon","Tue","Wed","Thu","Fri","Sat"];
  const monthNames = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];
  const result     = [];
  const today      = new Date();

  for (let i = 0; i < 14; i++) {
    const d  = new Date(today);
    d.setDate(today.getDate() + i);

    const yyyy = d.getFullYear();
    const mm   = String(d.getMonth() + 1).padStart(2, "0");
    const dd   = String(d.getDate()).padStart(2, "0");
    const dow  = d.getDay();

    result.push({
      id:       `${yyyy}-${mm}-${dd}`,
      day:      dayNames[dow],
      number:   String(d.getDate()),
      label:    `${dayNames[dow]}, ${monthNames[d.getMonth()]} ${d.getDate()}`,
      dayOfWeek: dow,
      disabled: dow === 5, // الجمعة دائماً عطلة
    });
  }
  return result;
}

let dates = generateDates();

// ============================================================
// STATE
// ============================================================
const state = {
  currentStep:  0,
  departmentId: departments[0].id,
  serviceId:    departments[0].services[0].id,
  dateId:       dates.find(d => !d.disabled)?.id || dates[0].id,
  time:         "",
  timeValue:    "",
  fullSlots:    [],
};

// ============================================================
// ELEMENTS
// ============================================================
const els = {
  form:              document.querySelector("#bookingForm"),
  steps:             [...document.querySelectorAll(".step")],
  panels:            [...document.querySelectorAll(".booking-step")],
  nextButton:        document.querySelector("#nextButton"),
  backButton:        document.querySelector("#backButton"),
  departmentList:    document.querySelector("#departmentList"),
  serviceList:       document.querySelector("#serviceList"),
  dateStrip:         document.querySelector("#dateStrip"),
  recommendedTimes:  document.querySelector("#recommendedTimes"),
  timeGrid:          document.querySelector("#timeGrid"),
  selectedDateLabel: document.querySelector("#selectedDateLabel"),
  fullName:          document.querySelector("#fullName"),
  phone:             document.querySelector("#phone"),
  countryCode:       document.querySelector("#countryCode"),
  email:             document.querySelector("#email"),
  insuranceStatus:   document.querySelector("#insuranceStatus"),
  earlyNotes:        document.querySelector("#earlyNotes"),
  confirmName:       document.querySelector("#confirmName"),
  confirmPhone:      document.querySelector("#confirmPhone"),
  visitNotes:        document.querySelector("#visitNotes"),
  receiptService:    document.querySelector("#receiptService"),
  receiptDate:       document.querySelector("#receiptDate"),
  receiptTime:       document.querySelector("#receiptTime"),
  receiptDuration:   document.querySelector("#receiptDuration"),
  receiptInsurance:  document.querySelector("#receiptInsurance"),
  basePrice:         document.querySelector("#basePrice"),
  totalPrice:        document.querySelector("#totalPrice"),
  toast:             document.querySelector("#toast"),
};

// ============================================================
// ICONS
// ============================================================
function departmentIcon() {
  return `<svg viewBox="0 0 24 24" aria-hidden="true">
    <path d="M3 21h18"/><path d="M5 21V7l8-4v18"/>
    <path d="M19 21V11l-6-3"/>
    <path d="M9 9h1M9 13h1M9 17h1M16 14h1M16 18h1"/>
  </svg>`;
}

function serviceIcon() {
  return `<svg viewBox="0 0 24 24" aria-hidden="true">
    <path d="M9 12h6"/><path d="M12 9v6"/>
    <path d="M7 4h10a2 2 0 0 1 2 2v14H5V6a2 2 0 0 1 2-2Z"/>
    <path d="M9 4V2h6v2"/>
  </svg>`;
}

// ============================================================
// HELPERS
// ============================================================
function getDepartment() {
  return departments.find(d => d.id === state.departmentId);
}

function getService() {
  return getDepartment().services.find(s => s.id === state.serviceId);
}

function getDate() {
  return dates.find(d => d.id === state.dateId);
}

function isSlotFull(slot) {
  return state.fullSlots.includes(slot.value);
}

// تحديث التواريخ حسب القسم المختار (عطلة القسم)
function updateDatesForDepartment() {
  const dept   = getDepartment();
  const offDay = dept.offDay ?? null;

  dates = generateDates().map(d => ({
    ...d,
    disabled: d.dayOfWeek === 5 || (offDay !== null && d.dayOfWeek === offDay),
  }));

  // إذا التاريخ المختار أصبح disabled، اختر أول متاح
  const selected = dates.find(d => d.id === state.dateId);
  if (!selected || selected.disabled) {
    const first = dates.find(d => !d.disabled);
    state.dateId = first?.id || dates[0].id;
  }
}

async function fetchFullSlots() {
  try {
    const service = getService();
    const res     = await fetch(
      `get_booked_slots.php?date=${state.dateId}&department=${state.departmentId}&service=${encodeURIComponent(service.title)}`
    );
    state.fullSlots = await res.json();
  } catch {
    state.fullSlots = [];
  }
}

// ============================================================
// RENDER
// ============================================================
function renderDepartments() {
  els.departmentList.innerHTML = departments.map(dept => {
    const hasOffDay = dept.offDay !== undefined;
    return `
      <button class="choice-card ${dept.id === state.departmentId ? "is-selected" : ""}"
              type="button" data-department="${dept.id}">
        <span class="icon-box">${departmentIcon()}</span>
        <span>
          <strong>${dept.title}</strong>
          <small>${dept.subtitle}</small>
          ${hasOffDay ? `<small style="color:#D97706;font-weight:600;">
            <i class="fas fa-info-circle"></i>
            ${dept.offDay===1?'عطلة الاثنين':'عطلة الثلاثاء'}
          </small>` : ''}
        </span>
      </button>
    `;
  }).join("");
}

function renderServices() {
  const dept = getDepartment();
  const isSpine = dept.id === 'spine-physio';

  els.serviceList.innerHTML = dept.services.map(svc => `
    <button class="choice-card ${svc.id === state.serviceId ? "is-selected" : ""}"
            type="button" data-service="${svc.id}">
      <span class="icon-box">${serviceIcon()}</span>
      <span>
        <strong>${svc.title}</strong>
        <small>${svc.duration} minutes</small>
        ${isSpine ? `<small style="color:#E11D48;font-weight:600;">
          <i class="fas fa-exclamation-circle"></i> حالة واحدة فقط لكل وقت
        </small>` : ''}
      </span>
      <span class="choice-meta">
        <strong>${svc.price} ILS</strong>
        <small>Service fee</small>
      </span>
    </button>
  `).join("");
}

function renderDates() {
  els.dateStrip.innerHTML = dates.map(date => `
    <button class="date-button
              ${date.id === state.dateId ? "is-selected" : ""}
              ${date.disabled           ? "is-disabled"  : ""}"
            type="button" data-date="${date.id}"
            ${date.disabled ? "disabled" : ""}
            title="${date.disabled ? (date.dayOfWeek === 5 ? 'Friday — Closed' : 'Day off for this department') : ''}">
      <span>${date.day}</span>
      <strong>${date.number}</strong>
      ${date.disabled ? `<small style="font-size:9px;color:#94A3B8;">Closed</small>` : ''}
    </button>
  `).join("");

  if (els.selectedDateLabel) {
    els.selectedDateLabel.textContent = getDate()?.label || "";
  }
}

function renderTimes() {
  const dept    = getDepartment();
  const isSpine = dept.id === 'spine-physio';

  const recommended = ALL_SLOTS.filter(s =>
    RECOMMENDED.includes(s.label) && !isSlotFull(s)
  );

  els.recommendedTimes.innerHTML = recommended.length
    ? recommended.map(slot => `
        <button class="time-button is-recommended
                  ${slot.label === state.time ? "is-selected" : ""}"
                type="button" data-time="${slot.label}" data-value="${slot.value}">
          ${slot.label}
        </button>
      `).join("")
    : `<p style="color:#94A3B8;font-size:13px;">No recommended slots available</p>`;

  els.timeGrid.innerHTML = ALL_SLOTS.map(slot => {
    const full = isSlotFull(slot);
    return `
      <button class="time-button
                ${slot.label === state.time ? "is-selected" : ""}
                ${full ? "is-full" : ""}"
              type="button"
              data-time="${slot.label}"
              data-value="${slot.value}"
              ${full ? "disabled" : ""}
              style="${full ? "opacity:0.45;cursor:not-allowed;" : ""}">
        ${slot.label}
        ${full ? `<small style="display:block;font-size:10px;color:#B91C1C;font-weight:700;">
          ${isSpine ? 'Booked' : 'Full (4/4)'}
        </small>` : ""}
      </button>
    `;
  }).join("");
}

function updateSummary() {
  const service = getService();
  const date    = getDate();

  els.receiptService.textContent   = service.title;
  els.receiptDate.textContent      = date?.label || "";
  els.receiptTime.textContent      = state.time  || "Not selected";
  els.receiptDuration.textContent  = `${service.duration} minutes`;
  els.receiptInsurance.textContent = els.insuranceStatus.value === "yes" ? "Has insurance" : "No insurance";
  els.basePrice.textContent        = `${service.price} ILS`;
  els.totalPrice.textContent       = `${service.price} ILS`;
}

function syncConfirmFields() {
  els.confirmName.value  = els.fullName.value;
  els.confirmPhone.value = `${els.countryCode.value} ${els.phone.value}`.trim();
  els.visitNotes.value   = els.earlyNotes.value;
}

function renderStepper() {
  els.steps.forEach((step, index) => {
    step.classList.toggle("is-active",   index === state.currentStep);
    step.classList.toggle("is-complete", index < state.currentStep);
    step.querySelector(".step-index").textContent =
      index < state.currentStep ? "✓" : index + 1;
  });

  els.panels.forEach((panel, index) => {
    panel.classList.toggle("is-visible", index === state.currentStep);
  });

  els.backButton.style.visibility =
    state.currentStep === 0 ? "hidden" : "visible";

  els.nextButton.textContent =
    state.currentStep === els.panels.length - 1 ? "Confirm Booking" : "Next";

  if (state.currentStep === 3) {
    syncConfirmFields();
    updateSummary();
  }
}

function goToStep(step) {
  state.currentStep = Math.max(0, Math.min(step, els.panels.length - 1));
  renderStepper();
}

// ============================================================
// VALIDATION
// ============================================================
function validateCurrentStep() {
  if (state.currentStep === 0) {
    const invalid = [els.fullName, els.phone].find(f => !f.value.trim());
    if (invalid) {
      invalid.focus();
      showToast("Please enter your name and phone number before continuing");
      return false;
    }
  }

  if (state.currentStep === 2 && !state.time) {
    showToast("Please select an appointment time");
    return false;
  }

  return true;
}

function showToast(message) {
  els.toast.textContent = message;
  els.toast.classList.add("is-visible");
  window.setTimeout(() => els.toast.classList.remove("is-visible"), 2600);
}

// ============================================================
// PAYLOAD
// ============================================================
function getPayload() {
  const service = getService();
  const date    = getDate();

  return {
    customer: {
      name:            els.confirmName.value || els.fullName.value,
      phone:           els.confirmPhone.value || `${els.countryCode.value} ${els.phone.value}`.trim(),
      email:           els.email.value,
      hasInsurance:    els.insuranceStatus.value === "yes",
      insuranceStatus: els.insuranceStatus.value,
      notes:           els.visitNotes.value,
    },
    appointment: {
      departmentId:    state.departmentId,
      serviceId:       state.serviceId,
      serviceTitle:    service.title,
      date:            state.dateId,
      dateLabel:       date?.label || "",
      time:            state.time,
      timeValue:       state.timeValue,
      durationMinutes: service.duration,
      totalPrice:      service.price,
      currency:        "ILS",
    },
  };
}

// ============================================================
// EVENTS
// ============================================================
els.departmentList.addEventListener("click", async (event) => {
  const button = event.target.closest("[data-department]");
  if (!button) return;

  state.departmentId = button.dataset.department;
  state.serviceId    = getDepartment().services[0].id;
  state.time         = "";
  state.timeValue    = "";

  // عدّل التواريخ حسب القسم الجديد
  updateDatesForDepartment();

  renderDepartments();
  renderServices();
  renderDates();

  await fetchFullSlots();
  renderTimes();
  updateSummary();
});

els.serviceList.addEventListener("click", async (event) => {
  const button = event.target.closest("[data-service]");
  if (!button) return;

  state.serviceId = button.dataset.service;
  state.time      = "";
  state.timeValue = "";

  renderServices();
  await fetchFullSlots();
  renderTimes();
  updateSummary();
});

els.dateStrip.addEventListener("click", async (event) => {
  const button = event.target.closest("[data-date]");
  if (!button || button.disabled) return;

  state.dateId    = button.dataset.date;
  state.time      = "";
  state.timeValue = "";

  renderDates();
  await fetchFullSlots();
  renderTimes();
  updateSummary();
});

function selectTime(event) {
  const button = event.target.closest("[data-time]");
  if (!button || button.disabled) return;

  state.time      = button.dataset.time;
  state.timeValue = button.dataset.value;
  renderTimes();
  updateSummary();
}

els.recommendedTimes.addEventListener("click", selectTime);
els.timeGrid.addEventListener("click", selectTime);
els.insuranceStatus.addEventListener("change", updateSummary);

// ============================================================
// NEXT BUTTON
// ============================================================
els.nextButton.addEventListener("click", async () => {
  if (!validateCurrentStep()) return;

  if (state.currentStep === 2) {
    await fetchFullSlots();
    renderTimes();

    if (!state.time) {
      showToast("Please select an appointment time");
      return;
    }
  }

  if (state.currentStep === els.panels.length - 1) {
    els.nextButton.textContent = "Saving...";
    els.nextButton.disabled    = true;

    fetch("save_booking.php", {
      method:  "POST",
      headers: { "Content-Type": "application/json" },
      body:    JSON.stringify(getPayload()),
    })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        showToast("✅ Booking confirmed successfully!");
        setTimeout(() => { window.location.href = "patient/dashboard.php"; }, 2000);
      } else {
        showToast("❌ " + (data.message || "Something went wrong. Please try again."));
        els.nextButton.textContent = "Confirm Booking";
        els.nextButton.disabled    = false;
      }
    })
    .catch(() => {
      showToast("❌ Connection error. Please try again.");
      els.nextButton.textContent = "Confirm Booking";
      els.nextButton.disabled    = false;
    });

    return;
  }

  goToStep(state.currentStep + 1);
});

els.backButton.addEventListener("click", () => goToStep(state.currentStep - 1));

els.steps.forEach((step) => {
  step.addEventListener("click", () => {
    const targetStep = Number(step.dataset.step);
    if (targetStep > state.currentStep && !validateCurrentStep()) return;
    goToStep(targetStep);
  });
});

// ============================================================
// INIT
// ============================================================
(async () => {
  updateDatesForDepartment();
  renderDepartments();
  renderServices();
  renderDates();
  await fetchFullSlots();

  const firstAvailable = ALL_SLOTS.find(s => !isSlotFull(s));
  if (firstAvailable) {
    state.time      = firstAvailable.label;
    state.timeValue = firstAvailable.value;
  }

  renderTimes();
  updateSummary();
  renderStepper();
})();