// Package health produit le rapport de santé envoyé ~1×/min : services, conteneurs, disques,
// processus les plus gourmands lors d'un pic. Lecture seule, aucune dépendance externe.
package health

// Report est poussé dans le lot d'ingestion (`health`). Les champs absents ne sont pas modifiés côté hub.
type Report struct {
	CPUCores   int          `json:"cpu_cores,omitempty"`
	UptimeSec  int64        `json:"uptime_sec,omitempty"`
	Services   *[]Service   `json:"services,omitempty"`
	Containers *[]Container `json:"containers,omitempty"`
	Disks      []Disk       `json:"disks,omitempty"`
	Top        *TopSnapshot `json:"top_processes,omitempty"`
}

// Service : unité systemd surveillée.
type Service struct {
	Name  string `json:"name"`
	State string `json:"state"` // active | failed | inactive | activating | deactivating
	Sub   string `json:"sub,omitempty"`
}

// Container : conteneur Docker d'un projet compose (ou étiqueté nocline.monitor=true).
type Container struct {
	Name   string `json:"name"`
	State  string `json:"state"` // running | exited | restarting | paused | dead | created
	Health string `json:"health,omitempty"`
	Image  string `json:"image,omitempty"`
}

// Disk : occupation d'une partition.
type Disk struct {
	Mount      string  `json:"mount"`
	FSType     string  `json:"fs"`
	UsedPct    float64 `json:"used_pct"`
	UsedBytes  uint64  `json:"used_bytes"`
	TotalBytes uint64  `json:"total_bytes"`
	InodesPct  float64 `json:"inodes_pct"`
}

// Process : une ligne du « top ».
type Process struct {
	PID      int     `json:"pid"`
	Name     string  `json:"name"`
	CPUPct   float64 `json:"cpu_pct"`
	MemBytes uint64  `json:"mem_bytes"`
}

// TopSnapshot : processus les plus gourmands au moment d'un pic.
type TopSnapshot struct {
	At     string    `json:"at"`
	Reason string    `json:"reason"` // cpu | mem
	CPU    []Process `json:"cpu"`
	Mem    []Process `json:"mem"`
}
