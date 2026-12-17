package health

import (
	"encoding/json"
	"sort"
	"strings"
)

type dockerContainer struct {
	Names  []string          `json:"Names"`
	Image  string            `json:"Image"`
	State  string            `json:"State"`
	Status string            `json:"Status"`
	Labels map[string]string `json:"Labels"`
}

// parseContainers garde les conteneurs de projets compose (services durables) ou étiquetés
// nocline.monitor=true ; nocline.monitor=false les exclut.
func parseContainers(body []byte) ([]Container, error) {
	var raw []dockerContainer
	if err := json.Unmarshal(body, &raw); err != nil {
		return nil, err
	}
	out := []Container{}
	for _, c := range raw {
		label := c.Labels["nocline.monitor"]
		_, compose := c.Labels["com.docker.compose.project"]
		if label == "false" || (!compose && label != "true") || len(c.Names) == 0 {
			continue
		}
		health := ""
		switch {
		case strings.Contains(c.Status, "(unhealthy)"):
			health = "unhealthy"
		case strings.Contains(c.Status, "(healthy)"):
			health = "healthy"
		case strings.Contains(c.Status, "(health: starting)"):
			health = "starting"
		}
		out = append(out, Container{
			Name:   strings.TrimPrefix(c.Names[0], "/"),
			State:  c.State,
			Health: health,
			Image:  c.Image,
		})
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Name < out[j].Name })
	return out, nil
}
