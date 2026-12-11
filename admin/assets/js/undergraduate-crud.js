(function () {

  const STORAGE_KEY = "tb_undergraduate_sections_final_v1";

  const HEADINGS = {
    "About The Program":
`The undergraduate program is designed to provide students with a strong academic foundation, critical thinking abilities, and practical readiness for modern professional environments. It emphasizes structured learning, ethical responsibility, effective communication, and problem-solving skills, enabling students to grow as competent graduates and lifelong learners.

Through a balanced approach of theory and applied learning, the program prepares students to adapt to evolving challenges, contribute responsibly to society, and pursue advanced academic and professional pathways in a global context.`,

    "Vision & Mission":
`The vision of the program is to develop capable graduates with strong analytical skills, professional integrity, and the confidence to contribute to national and global development. Its mission is to deliver quality education through modern teaching practices, hands-on learning opportunities, and continuous academic support that encourages innovation and excellence.`,

    "Program Objectives & Learning Outcomes":
`The program aims to strengthen students’ academic competence, technical understanding, and professional mindset. Graduates are expected to demonstrate sound problem-solving abilities, clear communication, ethical awareness, teamwork skills, and the capacity to apply theoretical knowledge in real-world scenarios.`,

    "Degree Information":
`This is an undergraduate (Bachelor’s) degree program offered through a structured academic system. The degree title, duration, total credits, semester/trimester format, and medium of instruction are defined by the university’s academic regulations and may vary by discipline. The program follows an outcome-based credit system with continuous evaluation.`,

    "Curriculum Structure":
`The curriculum is organized in a year-wise and semester/trimester-wise format. It typically includes core courses, supporting foundation courses, elective options, and practical components. Students progress from introductory topics to advanced areas, and complete a capstone/thesis or final project as well as internship/industrial training where applicable.`,

    "Core Academic Areas":
`The program covers fundamental and advanced subject areas relevant to the discipline. Core content usually develops a strong base in essential concepts, analytical methods, applied knowledge, and professional practice.`,

    "Laboratory & Learning Facilities":
`To support applied learning, the program may include laboratory sessions, practical workshops, and technology-supported learning spaces depending on the discipline.`,

    "Admission Requirements":
`Admission requirements generally include completion of higher secondary or equivalent qualifications, meeting minimum academic performance criteria, and submitting official academic documents.`,

    "Faculty & Academic Support":
`The program is supported by qualified faculty members with diverse academic and professional backgrounds.`,

    "Career Opportunities":
`Graduates are prepared for a wide range of career opportunities in relevant professional sectors.`,

    "Internship & Industry Linkage":
`Industry exposure is encouraged through internships, industrial training, practical projects, and collaborative learning activities.`,

    "Assessment & Grading Policy":
`The program follows a credit-based academic system with continuous assessment.`
  };

  const container = document.getElementById("ugSections");
  const btnSave = document.getElementById("ugSaveAll");
  const btnReset = document.getElementById("ugResetAll");

  function readData() {
    try {
      return JSON.parse(localStorage.getItem(STORAGE_KEY) || "{}");
    } catch {
      return {};
    }
  }

  function writeData(data) {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
  }

  function initData() {
    const existing = readData();
    if (Object.keys(existing).length === 0) {
      writeData(HEADINGS);
      return HEADINGS;
    }
    return existing;
  }

  function render() {
    const data = initData();
    container.innerHTML = "";

    Object.keys(HEADINGS).forEach((heading, index) => {

      const value = data[heading] || "";

      const card = document.createElement("div");
      card.className = "card mb-3";

      card.innerHTML = `
        <div class="card-body">
          <h5 class="mb-2">${index + 1}. ${heading}</h5>
          <textarea
            class="form-control ug-text"
            rows="6"
            data-heading="${heading}"
          >${escapeHtml(value)}</textarea>
        </div>
      `;

      container.appendChild(card);
    });
  }

  function saveAll() {
    const data = {};
    document.querySelectorAll(".ug-text").forEach(textarea => {
      data[textarea.dataset.heading] = textarea.value.trim();
    });
    writeData(data);
    alert("Saved Successfully!");
  }

  function resetAll() {
    if (!confirm("Reset all sections to default?")) return;
    writeData(HEADINGS);
    render();
  }

  function escapeHtml(str) {
    return String(str)
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  render();
  btnSave.addEventListener("click", saveAll);
  btnReset.addEventListener("click", resetAll);

})();
