<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:w="urn:schemas-microsoft-com:office:word"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta charset="UTF-8">
    <title>Laporan Praktik Kerja Lapangan — {{ $studentName }}</title>
    <style>
        body { font-family: 'Times New Roman', serif; font-size: 12pt; line-height: 1.5; margin: 2.5cm 2.5cm 2.5cm 3cm; }
        h1, h2, h3 { text-align: center; margin: 6pt 0; }
        .cover { text-align: center; page-break-after: always; }
        .page-break { page-break-before: always; }
        table.bio { width: 100%; border-collapse: collapse; margin: 14pt 0; }
        table.bio td { padding: 4pt; vertical-align: top; }
        table.sig { width: 100%; margin-top: 36pt; text-align: center; }
        p { text-align: justify; }
    </style>
</head>
<body>
    <div class="cover">
        <h2>LAPORAN PRAKTIK KERJA LAPANGAN (PKL)</h2>
        <h3>DI {{ strtoupper($dudiName) }}</h3>
        <br><br>
        <p style="text-align: center;">Diajukan sebagai salah satu syarat menyelesaikan program Praktik Kerja Lapangan<br>Tahun Ajaran {{ $academicYearName }}</p>
        <br><br><br>
        <p style="text-align: center;"><strong>Disusun Oleh:</strong></p>
        <table class="bio" style="width: 75%; margin: 12pt auto;">
            <tr><td style="width: 35%;">Nama</td><td>: {{ $studentName }}</td></tr>
            <tr><td>NIS</td><td>: {{ $studentNis }}</td></tr>
            <tr><td>Kelas</td><td>: {{ $classroomName }}</td></tr>
            <tr><td>Kompetensi Keahlian</td><td>: {{ $majorName }}</td></tr>
        </table>
        <br><br><br>
        <h3>SMK NEGERI 1 BANTUL</h3>
        <p style="text-align: center;">Jl. Parangtritis KM 11, Sabdodadi, Bantul, Daerah Istimewa Yogyakarta<br>{{ now('Asia/Jakarta')->year }}</p>
    </div>

    <div class="page-break">
        <h2>LEMBAR PENGESAHAN</h2>
        <p>Laporan Praktik Kerja Lapangan (PKL) ini telah diperiksa dan disahkan pada tanggal ......................... sebagai bukti telah melaksanakan Praktik Kerja Lapangan di <strong>{{ $dudiName }}</strong> ({{ $dudiAddress }}).</p>
        <table class="sig">
            <tr>
                <td style="width: 50%;">
                    Guru Pembimbing Sekolah,<br><br><br><br>
                    <strong><u>{{ $supervisorName }}</u></strong>
                </td>
                <td style="width: 50%;">
                    Pembimbing Industri,<br><br><br><br>
                    <strong><u>{{ $mentorName }}</u></strong>
                </td>
            </tr>
        </table>
    </div>

    <div class="page-break">
        <h2>BAB I — PENDAHULUAN</h2>
        <h3>1.1 Latar Belakang</h3>
        <p>[Tuliskan latar belakang pelaksanaan Praktik Kerja Lapangan di {{ $dudiName }}.]</p>
        <h3>1.2 Tujuan Praktik Kerja Lapangan</h3>
        <p>[Tuliskan tujuan pelaksanaan PKL sesuai kompetensi keahlian {{ $majorName }}.]</p>
        <h3>1.3 Waktu dan Tempat Pelaksanaan</h3>
        <p>Praktik Kerja Lapangan dilaksanakan di <strong>{{ $dudiName }}</strong> yang beralamat di {{ $dudiAddress }}.</p>

        <h2>BAB II — PROFIL INSTANSI / DUDI</h2>
        <h3>2.1 Sejarah Singkat {{ $dudiName }}</h3>
        <p>[Tuliskan sejarah dan bidang usaha instansi/perusahaan.]</p>
        <h3>2.2 Struktur Organisasi</h3>
        <p>[Lampirkan atau jelaskan struktur organisasi perusahaan.]</p>

        <h2>BAB III — PELAKSANAAN KEGIATAN PKL</h2>
        <h3>3.1 Uraian Tugas dan Pekerjaan</h3>
        <p>[Ringkas pekerjaan utama yang dilakukan selama PKL mengacu pada rekap Jurnal PKL bulanan.]</p>
        <h3>3.2 Kendala dan Solusi</h3>
        <p>[Jelaskan kendala teknis/non-teknis yang ditemui beserta cara mengatasinya.]</p>

        <h2>BAB IV — PENUTUP</h2>
        <h3>4.1 Kesimpulan</h3>
        <p>[Tuliskan kesimpulan hasil pelaksanaan PKL.]</p>
        <h3>4.2 Saran</h3>
        <p>[Tuliskan saran konstruktif untuk sekolah dan pihak industri.]</p>
    </div>
</body>
</html>
