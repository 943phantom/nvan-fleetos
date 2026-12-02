#!/usr/bin/env bash
# infra/oracle/bootstrap.sh
# NVAN FleetOS — Chapter 1 Oracle Cloud (Ubuntu 22.04/24.04 ARM64 & x86_64) Bootstrap
# Idempotent server provisioning script with specification verification, Docker CE setup,
# kernel tuning, UFW firewall hardening, and repository initialization.

set -euo pipefail

REPO_URL="${NVAN_REPO_URL:-https://github.com/943phantom/nvan-fleetos.git}"
INSTALL_DIR="${NVAN_INSTALL_DIR:-/opt/nvan-fleetos}"
ENABLE_DIRECT_HTTP="${ENABLE_DIRECT_HTTP:-false}"
MIN_RAM_MB="${MIN_RAM_MB:-3500}"
MIN_DISK_GB="${MIN_DISK_GB:-25}"

info()    { printf '\033[0;36m[INFO]\033[0m %s\n' "$*"; }
success() { printf '\033[0;32m[ OK ]\033[0m %s\n' "$*"; }
warn()    { printf '\033[1;33m[WARN]\033[0m %s\n' "$*"; }
error()   { printf '\033[0;31m[FAIL]\033[0m %s\n' "$*" >&2; }

check_host_specs() {
  info "Auditing host hardware and OS specifications..."
  local arch cpus ram_mb disk_gb os_id
  arch="$(uname -m)"
  cpus="$(nproc)"
  ram_mb="$(awk '/MemTotal/ {printf "%d", $2/1024}' /proc/meminfo)"
  disk_gb="$(df -BG --output=avail / | tail -n1 | tr -dc '0-9')"
  os_id="$(. /etc/os-release && echo "${PRETTY_NAME}")"

  info "Detected: ${os_id} | Arch=${arch} | CPUs=${cpus} | RAM=${ram_mb} MiB | FreeDisk=${disk_gb} GiB"

  case "${arch}" in
    x86_64|aarch64) success "Supported architecture: ${arch}" ;;
    *) error "Unsupported CPU architecture: ${arch}"; exit 1 ;;
  esac

  if [ "${ram_mb}" -lt "${MIN_RAM_MB}" ]; then
    error "Insufficient RAM (${ram_mb} MiB < ${MIN_RAM_MB} MiB minimum for full 8-container Fleetbase stack)."
    error "Use Oracle Always Free Ampere A1 (4 OCPUs / 24 GB RAM) or override MIN_RAM_MB only for partial tests."
    exit 1
  fi
  success "RAM check passed (${ram_mb} MiB)"

  if [ "${disk_gb}" -lt "${MIN_DISK_GB}" ]; then
    error "Insufficient free disk (${disk_gb} GiB < ${MIN_DISK_GB} GiB)."
    exit 1
  fi
  success "Disk check passed (${disk_gb} GiB free)"
}

install_dependencies() {
  info "Installing Docker Engine, Compose v2, and base utilities..."
  export DEBIAN_FRONTEND=noninteractive
  sudo apt-get update -y
  sudo apt-get install -y ca-certificates curl git jq openssl ufw

  if ! command -v docker >/dev/null 2>&1; then
    curl -fsSL https://get.docker.com | sudo sh
    sudo usermod -aG docker "${USER}" || true
  fi
  sudo systemctl enable --now docker
  docker --version
  docker compose version
  success "Docker Engine & Compose v2 ready"
}

configure_system_tuning() {
  info "Applying kernel tuning and swap safety buffer..."
  if [ ! -f /swapfile ] && [ "$(swapon --show | wc -l)" -eq 0 ]; then
    sudo fallocate -l 4G /swapfile
    sudo chmod 600 /swapfile
    sudo mkswap /swapfile
    sudo swapon /swapfile
    echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab >/dev/null
    success "4G swapfile configured"
  else
    success "Swap already active"
  fi

  sudo tee /etc/sysctl.d/99-nvan-fleetos.conf >/dev/null <<'EOF'
vm.overcommit_memory = 1
vm.swappiness = 10
fs.inotify.max_user_watches = 524288
net.core.somaxconn = 4096
EOF
  sudo sysctl --system >/dev/null
  success "Kernel sysctl tuning applied"
}

configure_firewall() {
  info "Hardening UFW firewall..."
  sudo ufw default deny incoming
  sudo ufw default allow outgoing
  sudo ufw allow 22/tcp comment 'SSH'
  if [ "${ENABLE_DIRECT_HTTP}" = "true" ]; then
    sudo ufw allow 80/tcp comment 'HTTP'
    sudo ufw allow 443/tcp comment 'HTTPS'
    warn "Direct HTTP/HTTPS ports opened (ensure Oracle OCI VCN Security List also allows 80/443)."
  else
    info "Keeping HTTP/HTTPS ports closed (Cloudflare Tunnel mode)."
  fi
  sudo ufw --force enable
  success "Firewall configured"
}

setup_repository() {
  info "Setting up NVAN FleetOS repository at ${INSTALL_DIR}..."
  if [ ! -d "${INSTALL_DIR}/.git" ]; then
    sudo mkdir -p "${INSTALL_DIR}"
    sudo chown -R "${USER}:${USER}" "${INSTALL_DIR}"
    git clone --recurse-submodules "${REPO_URL}" "${INSTALL_DIR}"
  else
    git -C "${INSTALL_DIR}" pull --ff-only
    git -C "${INSTALL_DIR}" submodule update --init --recursive
  fi

  if [ ! -f "${INSTALL_DIR}/.env" ]; then
    cp "${INSTALL_DIR}/infra/oracle/.env.oracle.example" "${INSTALL_DIR}/.env"
    local sc_key
    sc_key="$(openssl rand -hex 32)"
    sed -i "s|replace_with_64_hex_chars_generated_by_openssl_rand_hex_32|${sc_key}|g" "${INSTALL_DIR}/.env"
    success "Generated ${INSTALL_DIR}/.env with fresh SocketCluster key"
  fi

  if [ ! -f "${INSTALL_DIR}/api/.env" ]; then
    local app_key
    app_key="base64:$(openssl rand -base64 32 | tr -d '\n')"
    printf 'APP_KEY=%s\n' "${app_key}" > "${INSTALL_DIR}/api/.env"
    success "Created ${INSTALL_DIR}/api/.env with generated APP_KEY"
  fi

  if [ ! -f "${INSTALL_DIR}/console/fleetbase.config.json" ]; then
    cat > "${INSTALL_DIR}/console/fleetbase.config.json" <<'JSON'
{
  "API_HOST": "http://localhost:8000",
  "SOCKETCLUSTER_HOST": "localhost",
  "SOCKETCLUSTER_PORT": "38000",
  "SOCKETCLUSTER_SECURE": "false"
}
JSON
    success "Created ${INSTALL_DIR}/console/fleetbase.config.json"
  fi
}

main() {
  check_host_specs
  install_dependencies
  configure_system_tuning
  configure_firewall
  setup_repository

  echo
  success "NVAN FleetOS Oracle bootstrap complete!"
  info "Next steps:"
  info "  1. Edit ${INSTALL_DIR}/.env with your domain, Cloudflare Tunnel token, and R2 keys."
  info "  2. Launch stack: cd ${INSTALL_DIR} && docker compose -f docker-compose.yml -f docker-compose.oracle.yml --profile tunnel up -d"
}

main "$@"
