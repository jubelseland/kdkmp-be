<?php

return [

  /*
    |--------------------------------------------------------------------------
    | Validation Language Lines (Bahasa Indonesia)
    |--------------------------------------------------------------------------
    |
    | Pesan error validasi dalam bahasa Indonesia yang user-friendly
    |
    */

  'accepted' => ':attribute harus diterima.',
  'accepted_if' => ':attribute harus diterima ketika :other bernilai :value.',
  'active_url' => ':attribute harus berupa URL yang valid.',
  'after' => ':attribute harus berupa tanggal setelah :date.',
  'after_or_equal' => ':attribute harus berupa tanggal setelah atau sama dengan :date.',
  'alpha' => ':attribute hanya boleh berisi huruf.',
  'alpha_dash' => ':attribute hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
  'alpha_num' => ':attribute hanya boleh berisi huruf dan angka.',
  'any_of' => ':attribute tidak valid.',
  'array' => ':attribute harus berupa array.',
  'ascii' => ':attribute hanya boleh berisi karakter alfanumerik dan simbol byte tunggal.',
  'before' => ':attribute harus berupa tanggal sebelum :date.',
  'before_or_equal' => ':attribute harus berupa tanggal sebelum atau sama dengan :date.',
  'between' => [
    'array' => ':attribute harus memiliki :min sampai :max item.',
    'file' => ':attribute harus berukuran antara :min sampai :max kilobyte.',
    'numeric' => ':attribute harus bernilai antara :min sampai :max.',
    'string' => ':attribute harus berisi :min sampai :max karakter.',
  ],
  'boolean' => ':attribute harus bernilai benar atau salah.',
  'can' => ':attribute berisi nilai yang tidak diizinkan.',
  'confirmed' => 'Konfirmasi :attribute tidak cocok.',
  'contains' => ':attribute tidak memiliki nilai yang diperlukan.',
  'current_password' => 'Kata sandi salah.',
  'date' => ':attribute harus berupa tanggal yang valid.',
  'date_equals' => ':attribute harus berupa tanggal yang sama dengan :date.',
  'date_format' => ':attribute harus sesuai dengan format :format.',
  'decimal' => ':attribute harus memiliki :decimal angka desimal.',
  'declined' => ':attribute harus ditolak.',
  'declined_if' => ':attribute harus ditolak ketika :other bernilai :value.',
  'different' => ':attribute dan :other harus berbeda.',
  'digits' => ':attribute harus terdiri dari :digits digit.',
  'digits_between' => ':attribute harus terdiri dari :min sampai :max digit.',
  'dimensions' => ':attribute memiliki dimensi gambar yang tidak valid.',
  'distinct' => ':attribute memiliki nilai yang duplikat.',
  'doesnt_contain' => ':attribute tidak boleh mengandung: :values.',
  'doesnt_end_with' => ':attribute tidak boleh diakhiri dengan: :values.',
  'doesnt_start_with' => ':attribute tidak boleh diawali dengan: :values.',
  'email' => ':attribute harus berupa alamat email yang valid.',
  'ends_with' => ':attribute harus diakhiri dengan salah satu dari: :values.',
  'enum' => ':attribute yang dipilih tidak valid.',
  'exists' => ':attribute yang dipilih tidak valid.',
  'extensions' => ':attribute harus memiliki salah satu ekstensi berikut: :values.',
  'file' => ':attribute harus berupa file.',
  'filled' => ':attribute harus memiliki nilai.',
  'gt' => [
    'array' => ':attribute harus memiliki lebih dari :value item.',
    'file' => ':attribute harus lebih besar dari :value kilobyte.',
    'numeric' => ':attribute harus lebih besar dari :value.',
    'string' => ':attribute harus lebih dari :value karakter.',
  ],
  'gte' => [
    'array' => ':attribute harus memiliki :value item atau lebih.',
    'file' => ':attribute harus lebih besar atau sama dengan :value kilobyte.',
    'numeric' => ':attribute harus lebih besar atau sama dengan :value.',
    'string' => ':attribute harus lebih dari atau sama dengan :value karakter.',
  ],
  'hex_color' => ':attribute harus berupa warna heksadesimal yang valid.',
  'image' => ':attribute harus berupa gambar.',
  'in' => ':attribute yang dipilih tidak valid.',
  'in_array' => ':attribute harus ada di :other.',
  'in_array_keys' => ':attribute harus berisi setidaknya salah satu kunci berikut: :values.',
  'integer' => ':attribute harus berupa bilangan bulat.',
  'ip' => ':attribute harus berupa alamat IP yang valid.',
  'ipv4' => ':attribute harus berupa alamat IPv4 yang valid.',
  'ipv6' => ':attribute harus berupa alamat IPv6 yang valid.',
  'json' => ':attribute harus berupa string JSON yang valid.',
  'list' => ':attribute harus berupa daftar.',
  'lowercase' => ':attribute harus berupa huruf kecil.',
  'lt' => [
    'array' => ':attribute harus memiliki kurang dari :value item.',
    'file' => ':attribute harus lebih kecil dari :value kilobyte.',
    'numeric' => ':attribute harus lebih kecil dari :value.',
    'string' => ':attribute harus kurang dari :value karakter.',
  ],
  'lte' => [
    'array' => ':attribute tidak boleh memiliki lebih dari :value item.',
    'file' => ':attribute harus lebih kecil atau sama dengan :value kilobyte.',
    'numeric' => ':attribute harus lebih kecil atau sama dengan :value.',
    'string' => ':attribute harus kurang dari atau sama dengan :value karakter.',
  ],
  'mac_address' => ':attribute harus berupa alamat MAC yang valid.',
  'max' => [
    'array' => ':attribute tidak boleh memiliki lebih dari :max item.',
    'file' => ':attribute tidak boleh lebih besar dari :max kilobyte.',
    'numeric' => ':attribute tidak boleh lebih besar dari :max.',
    'string' => ':attribute tidak boleh lebih dari :max karakter.',
  ],
  'max_digits' => ':attribute tidak boleh memiliki lebih dari :max digit.',
  'mimes' => ':attribute harus berupa file bertipe: :values.',
  'mimetypes' => ':attribute harus berupa file bertipe: :values.',
  'min' => [
    'array' => ':attribute harus memiliki setidaknya :min item.',
    'file' => ':attribute harus berukuran setidaknya :min kilobyte.',
    'numeric' => ':attribute harus bernilai setidaknya :min.',
    'string' => ':attribute harus berisi setidaknya :min karakter.',
  ],
  'min_digits' => ':attribute harus memiliki setidaknya :min digit.',
  'missing' => ':attribute harus kosong.',
  'missing_if' => ':attribute harus kosong ketika :other bernilai :value.',
  'missing_unless' => ':attribute harus kosong kecuali :other bernilai :value.',
  'missing_with' => ':attribute harus kosong ketika :values ada.',
  'missing_with_all' => ':attribute harus kosong ketika :values ada.',
  'multiple_of' => ':attribute harus merupakan kelipatan dari :value.',
  'not_in' => ':attribute yang dipilih tidak valid.',
  'not_regex' => 'Format :attribute tidak valid.',
  'numeric' => ':attribute harus berupa angka.',
  'password' => [
    'letters' => ':attribute harus mengandung setidaknya satu huruf.',
    'mixed' => ':attribute harus mengandung setidaknya satu huruf besar dan satu huruf kecil.',
    'numbers' => ':attribute harus mengandung setidaknya satu angka.',
    'symbols' => ':attribute harus mengandung setidaknya satu simbol.',
    'uncompromised' => ':attribute yang diberikan telah muncul dalam kebocoran data. Silakan pilih :attribute yang berbeda.',
  ],
  'present' => ':attribute harus ada.',
  'present_if' => ':attribute harus ada ketika :other bernilai :value.',
  'present_unless' => ':attribute harus ada kecuali :other bernilai :value.',
  'present_with' => ':attribute harus ada ketika :values ada.',
  'present_with_all' => ':attribute harus ada ketika :values ada.',
  'prohibited' => ':attribute tidak diperbolehkan.',
  'prohibited_if' => ':attribute tidak diperbolehkan ketika :other bernilai :value.',
  'prohibited_if_accepted' => ':attribute tidak diperbolehkan ketika :other diterima.',
  'prohibited_if_declined' => ':attribute tidak diperbolehkan ketika :other ditolak.',
  'prohibited_unless' => ':attribute tidak diperbolehkan kecuali :other bernilai :values.',
  'prohibits' => ':attribute melarang :other untuk ada.',
  'regex' => 'Format :attribute tidak valid.',
  'required' => ':attribute wajib diisi.',
  'required_array_keys' => ':attribute harus berisi entri untuk: :values.',
  'required_if' => ':attribute wajib diisi ketika :other bernilai :value.',
  'required_if_accepted' => ':attribute wajib diisi ketika :other diterima.',
  'required_if_declined' => ':attribute wajib diisi ketika :other ditolak.',
  'required_unless' => ':attribute wajib diisi kecuali :other bernilai :values.',
  'required_with' => ':attribute wajib diisi ketika :values ada.',
  'required_with_all' => ':attribute wajib diisi ketika :values ada.',
  'required_without' => ':attribute wajib diisi ketika :values tidak ada.',
  'required_without_all' => ':attribute wajib diisi ketika tidak ada satupun dari :values yang ada.',
  'same' => ':attribute harus sama dengan :other.',
  'size' => [
    'array' => ':attribute harus berisi :size item.',
    'file' => ':attribute harus berukuran :size kilobyte.',
    'numeric' => ':attribute harus bernilai :size.',
    'string' => ':attribute harus berisi :size karakter.',
  ],
  'starts_with' => ':attribute harus diawali dengan salah satu dari: :values.',
  'string' => ':attribute harus berupa teks.',
  'timezone' => ':attribute harus berupa zona waktu yang valid.',
  'unique' => ':attribute sudah digunakan.',
  'uploaded' => ':attribute gagal diunggah.',
  'uppercase' => ':attribute harus berupa huruf besar.',
  'url' => ':attribute harus berupa URL yang valid.',
  'ulid' => ':attribute harus berupa ULID yang valid.',
  'uuid' => ':attribute harus berupa UUID yang valid.',

  /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Di sini Anda dapat menentukan pesan validasi khusus untuk atribut
    | menggunakan konvensi "attribute.rule" untuk menamai baris.
    |
    */

  'custom' => [
    'nik' => [
      'unique' => 'NIK ini sudah terdaftar dalam sistem.',
      'min' => 'NIK harus terdiri dari 16 digit.',
      'max' => 'NIK harus terdiri dari 16 digit.',
    ],
    'phone' => [
      'unique' => 'Nomor telepon ini sudah terdaftar.',
    ],
    'email' => [
      'unique' => 'Email ini sudah terdaftar.',
    ],
    'full_name' => [
      'required' => 'Nama lengkap wajib diisi.',
    ],
    'gender' => [
      'required' => 'Jenis kelamin wajib dipilih.',
    ],
    'address' => [
      'required' => 'Alamat wajib diisi.',
    ],
  ],

  /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | Baris bahasa berikut digunakan untuk menukar placeholder atribut
    | dengan sesuatu yang lebih ramah pembaca seperti "Alamat E-Mail"
    | daripada "email". Ini membantu membuat pesan lebih ekspresif.
    |
    */

  'attributes' => [
    'nik' => 'NIK',
    'full_name' => 'Nama Lengkap',
    'phone' => 'No. Telepon',
    'birth_place' => 'Tempat Lahir',
    'birth_date' => 'Tanggal Lahir',
    'gender' => 'Jenis Kelamin',
    'address' => 'Alamat',
    'occupation' => 'Pekerjaan',
    'education' => 'Pendidikan',
    'monthly_income' => 'Penghasilan Bulanan',
    'emergency_contact_name' => 'Nama Kontak Darurat',
    'emergency_contact_phone' => 'No. Telepon Kontak Darurat',
    'profile_photo' => 'Foto Profil',
    'join_date' => 'Tanggal Bergabung',
    'resign_date' => 'Tanggal Keluar',
    'email' => 'Email',
    'password' => 'Kata Sandi',
    'name' => 'Nama',
    'user.name' => 'Nama Pengguna',
    'user.email' => 'Email',
    'user.password' => 'Kata Sandi',
  ],

];
